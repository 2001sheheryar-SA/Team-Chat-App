<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChannelService
{
    public function create(User $actor, Team $team, array $data): Channel
    {
        Gate::forUser($actor)->authorize('create', [Channel::class, $team]);
        // Gate::authorize('create', [Channel::class, $team]);

        // return DB::transaction(function () use ($actor, $team, $data): Channel {
        $channel = Channel::create([
            'company_id' => (string) $team->company_id,
            'team_id' => (string) $team->getKey(),
            'creator_id' => (string) $actor->getKey(),
            'name' => trim((string) $data['name']),
            'type' => $data['type'],
            'description' => $data['description'] ?? null,
            ...$this->resolveMessagePermissionData($data, $team, $actor),
        ]);

        $this->ensureMembership($channel, $actor, $actor);

        return $channel;
        // });
    }

    public function ensureAnnouncementChannel(Team $team, User $creator): Channel
    {
        $channel = Channel::query()
            ->where('team_id', (string) $team->getKey())
            ->where('name', Channel::DEFAULT_ANNOUNCEMENT_NAME)
            ->where('type', 'public')
            ->first();

        if (! $channel) {
            $channel = Channel::create([
                'company_id' => (string) $team->company_id,
                'team_id' => (string) $team->getKey(),
                'creator_id' => (string) $creator->getKey(),
                'name' => Channel::DEFAULT_ANNOUNCEMENT_NAME,
                'type' => 'public',
                'description' => null,
                'message_permission' => Channel::DEFAULT_MESSAGE_PERMISSION,
                'allowed_sender_ids' => [],
            ]);
        }

        $this->ensureMembership($channel, $creator, $creator);

        return $channel;
    }

    public function ensureMembership(Channel $channel, User $member, User $actor): ChannelMember
    {
        $existing = $this->activeMembership($channel, $member);

        if ($existing) {
            return $existing;
        }

        return $this->createMembership($channel, $member, $actor);
    }

    /**
     * @return array{channel: Channel, created: bool}
     */
    public function createOrFindDirect(User $actor, User $otherUser, Company $company): array
    {
        if ((string) $actor->getKey() === (string) $otherUser->getKey()) {
            throw new ApiException('A direct channel requires two different users.', 400);
        }

        if (
            ! TeamService::isCompanyMember($company, (string) $actor->getKey())
            || ! TeamService::isCompanyMember($company, (string) $otherUser->getKey())
        ) {
            throw new ApiException('Both users must be members of this company.', 403);
        }

        $participantIds = [
            (string) $actor->getKey(),
            (string) $otherUser->getKey(),
        ];
        sort($participantIds, SORT_STRING);

        $directKey = hash('sha256', implode(':', [
            (string) $company->getKey(),
            ...$participantIds,
        ]));

        // return DB::transaction(function () use ($actor, $otherUser, $company, $directKey): array {
        $existing = Channel::query()
            ->where('company_id', (string) $company->getKey())
            ->where('direct_key', $directKey)
            ->first();

        if ($existing) {
            $membership = $this->activeMembership($existing, $actor);
            if ($membership && ! $membership->is_recent) {
                $membership->update(['is_recent' => true]);
            }

            return ['channel' => $existing, 'created' => false];
        }

        $channel = Channel::create([
            'company_id' => (string) $company->getKey(),
            'team_id' => null,
            'creator_id' => (string) $actor->getKey(),
            'name' => null,
            'type' => 'direct',
            'description' => null,
            'direct_key' => $directKey,
            'message_permission' => Channel::DEFAULT_MESSAGE_PERMISSION,
            'allowed_sender_ids' => [],
            'last_message_at' => null,
        ]);

        $this->ensureMembership($channel, $actor, $actor);
        $this->ensureMembership($channel, $otherUser, $actor);

        return ['channel' => $channel, 'created' => true];
        // });
    }

    public function update(User $actor, Channel $channel, array $data): Channel
    {
        Gate::forUser($actor)->authorize('update', $channel);

        $updates = [];

        if (array_key_exists('name', $data)) {
            $updates['name'] = trim((string) $data['name']);
        }

        if (array_key_exists('type', $data)) {
            $updates['type'] = $data['type'];
        }

        if (array_key_exists('description', $data)) {
            $updates['description'] = $data['description'];
        }

        if (array_key_exists('message_permission', $data)
            || array_key_exists('allowed_sender_ids', $data)) {
            $updates = [
                ...$updates,
                ...$this->resolveMessagePermissionData($data, $channel->team, $actor, $channel),
            ];
        }

        $channel->fill($updates);
        $channel->save();

        return $channel->refresh();
    }

    public function delete(User $actor, Channel $channel): void
    {
        Gate::forUser($actor)->authorize('delete', $channel);
        $channel->delete();
    }

    public function join(User $actor, Channel $channel): ChannelMember
    {
        Gate::forUser($actor)->authorize('join', $channel);

        if ($this->activeMembership($channel, $actor)) {
            throw new ApiException(
                'You are already an active channel member.',
                409
            );
        }

        return $this->createMembership($channel, $actor, $actor);
        // return $this->ensureMembership($channel, $actor, $actor);
    }

    public function addMember(User $actor, Channel $channel, User $member): ChannelMember
    {
        return $this->addMembers($actor, $channel, [$member])[0];
    }

    /**
     * @param  list<User>  $members
     * @return list<ChannelMember>
     */
    public function addMembers(User $actor, Channel $channel, array $members): array
    {
        foreach ($members as $member) {
            Gate::forUser($actor)->authorize('addMember', [$channel, $member]);

            if ($this->activeMembership($channel, $member)) {
                throw new ApiException(
                    'User is already an active channel member.',
                    409
                );
            }
        }

        return array_map(
            fn (User $member): ChannelMember => $this->createMembership($channel, $member, $actor),
            $members
        );
    }

    public function removeMember(User $actor, Channel $channel, User $member): void
    {
        Gate::forUser($actor)->authorize('removeMember', [$channel, $member]);

        $membership = $this->activeMembership($channel, $member);

        if (! $membership) {
            throw new ApiException('The user is not an active channel member.', 404);
        }

        $membership->delete();
        $this->removeAllowedSender($channel, $member);
    }

    public function leave(User $actor, Channel $channel): void
    {
        Gate::forUser($actor)->authorize('leave', $channel);

        $membership = $this->activeMembership($channel, $actor);

        if (! $membership) {
            throw new ApiException('You are not an active channel member.', 404);
        }

        $membership->delete();
        $this->removeAllowedSender($channel, $actor);
    }

    /**
     * @return array{message_permission: string, allowed_sender_ids: list<string>}
     */
    private function resolveMessagePermissionData(
        array $data,
        Team $team,
        User $actor,
        ?Channel $channel = null
    ): array {
        $permission = (string) ($data['message_permission']
            ?? $channel?->message_permission
            ?? Channel::DEFAULT_MESSAGE_PERMISSION);
        $allowedSenderIds = array_values(array_unique(array_map(
            'strval',
            $data['allowed_sender_ids']
                ?? ($channel?->allowed_sender_ids ?? [])
        )));

        if (! Channel::isValidMessagePermission($permission)) {
            throw new ApiException('Invalid message permission.', 400);
        }

        if ($permission !== 'selected_members') {
            if ($allowedSenderIds !== [] && array_key_exists('allowed_sender_ids', $data)) {
                throw new ApiException(
                    'Allowed sender IDs can only be provided for selected members permission.',
                    400
                );
            }

            return [
                'message_permission' => $permission,
                'allowed_sender_ids' => [],
            ];
        }

        if ($allowedSenderIds === []) {
            throw new ApiException(
                'At least one allowed sender is required for selected members permission.',
                400
            );
        }

        foreach ($allowedSenderIds as $senderId) {
            if ((string) $actor->getKey() === $senderId) {
                continue;
            }

            if (! in_array($senderId, array_map(
                'strval',
                is_array($team->user_ids ?? null) ? $team->user_ids : []
            ), true)) {
                throw new ApiException(
                    'All selected senders must be members of this team.',
                    400
                );
            }

            if (! $channel || ! $this->activeMembershipById($channel, $senderId)) {
                throw new ApiException(
                    'All selected senders must be active members of this channel.',
                    400
                );
            }
        }

        return [
            'message_permission' => $permission,
            'allowed_sender_ids' => $allowedSenderIds,
        ];
    }

    private function removeAllowedSender(Channel $channel, User $member): void
    {
        $allowedSenderIds = array_values(array_filter(
            array_map('strval', $channel->allowed_sender_ids ?? []),
            fn (string $id): bool => $id !== (string) $member->getKey()
        ));

        if ($allowedSenderIds !== ($channel->allowed_sender_ids ?? [])) {
            $channel->forceFill(['allowed_sender_ids' => $allowedSenderIds])->save();
        }
    }

    private function createMembership(Channel $channel, User $member, User $actor): ChannelMember
    {
        return ChannelMember::create([
            'channel_id' => (string) $channel->getKey(),
            'added_by' => (string) $actor->getKey(),
            'joined_by' => (string) $member->getKey(),
            'joined_date' => now(),
            'is_recent' => true,
        ]);
    }

    private function activeMembership(Channel $channel, User $member): ?ChannelMember
    {
        return $this->activeMembershipById($channel, (string) $member->getKey());
    }

    private function activeMembershipById(Channel $channel, string $memberId): ?ChannelMember
    {
        return ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->where('joined_by', $memberId)
            ->whereNull('deleted_at')
            ->first();
    }
}
