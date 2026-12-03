<?php

namespace App\Policies;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ChannelPolicy
{
    public function viewAny(User $user, Team $team): Response
    {
        return $this->isTeamMember($user, $team)
            ? Response::allow()
            : Response::deny('You are not a member of this team.');
    }

    public function view(User $user, Channel $channel): Response
    {
        if ($channel->type === 'direct') {
            return $this->isChannelMember($user, $channel)
                ? Response::allow()
                : Response::deny('You are not a member of this direct channel.');
        }

        if (! $this->isTeamMember($user, $channel->team)) {
            return Response::deny('You are not a member of this team.');
        }

        if ($channel->type === 'public' || $this->isChannelMember($user, $channel)) {
            return Response::allow();
        }

        return Response::deny('You are not a member of this private channel.');
    }

    public function create(User $user, Team $team): Response
    {
        return $this->isTeamMember($user, $team)
            ? Response::allow()
            : Response::deny('You are not a member of this team.');
    }

    public function update(User $user, Channel $channel): Response
    {
        return $this->isCreator($user, $channel)
            ? Response::allow()
            : Response::deny('Only the channel creator can update this channel.');
    }

    public function delete(User $user, Channel $channel): Response
    {
        return $this->isCreator($user, $channel)
            ? Response::allow()
            : Response::deny('Only the channel creator can delete this channel.');
    }

    public function join(User $user, Channel $channel): Response
    {
        if (! in_array($channel->type, Channel::TEAM_TYPES, true)) {
            return Response::deny('Direct channels do not support team membership operations.');
        }

        if ($channel->type !== 'public') {
            return Response::deny('Private channels require an invitation.');
        }

        return $this->isTeamMember($user, $channel->team)
            ? Response::allow()
            : Response::deny('You are not a member of this team.');
    }

    public function addMember(User $user, Channel $channel, User $member): Response
    {
        if (! in_array($channel->type, Channel::TEAM_TYPES, true)) {
            return Response::deny('Direct channels do not support team membership operations.');
        }

        if (! $this->isTeamMember($user, $channel->team)) {
            return Response::deny('You are not a member of this team.');
        }

        if ($channel->type === 'private' && ! $this->isChannelMember($user, $channel)) {
            return Response::deny('You must be a channel member to manage private-channel members.');
        }

        return $this->isTeamMember($member, $channel->team)
            ? Response::allow()
            : Response::deny('The selected user is not a member of this team.');
    }

    public function removeMember(User $user, Channel $channel, User $member): Response
    {
        if (! in_array($channel->type, Channel::TEAM_TYPES, true)) {
            return Response::deny('Direct channels do not support team membership operations.');
        }

        if (! $this->isCreator($user, $channel)) {
            return Response::deny('Only the channel creator can remove channel members.');
        }

        return ! $this->isCreator($member, $channel)
            ? Response::allow()
            : Response::deny('The channel creator cannot be removed.');
    }

    public function leave(User $user, Channel $channel): Response
    {
        if (! in_array($channel->type, Channel::TEAM_TYPES, true)) {
            return Response::deny('Direct channels do not support team membership operations.');
        }

        return ! $this->isCreator($user, $channel)
            ? Response::allow()
            : Response::deny('The channel creator cannot leave the channel.');
    }

    public function sendMessage(User $user, Channel $channel): Response
    {
        if (! $this->isChannelMember($user, $channel)) {
            return Response::deny('You are not a member of this channel.');
        }

        $permission = $channel->message_permission ?? Channel::DEFAULT_MESSAGE_PERMISSION;

        if ($permission === 'everyone') {
            return Response::allow();
        }

        if ($this->isCreator($user, $channel)) {
            return Response::allow();
        }

        if (
            $permission === 'selected_members'
            && in_array((string) $user->getKey(), array_map(
                'strval',
                is_array($channel->allowed_sender_ids ?? null)
                    ? $channel->allowed_sender_ids
                    : []
            ), true)
        ) {
            return Response::allow();
        }

        return Response::deny(
            $permission === 'creator_only'
                ? 'Only the channel creator can send messages in this channel.'
                : 'You are not included in this channel\'s allowed senders.'
        );
    }

    private function isCreator(User $user, Channel $channel): bool
    {
        return (string) $channel->creator_id === (string) $user->getKey();
    }

    private function isTeamMember(User $user, Team $team): bool
    {
        return in_array((string) $user->getKey(), array_map(
            'strval',
            is_array($team->user_ids ?? null) ? $team->user_ids : []
        ), true);
    }

    private function isChannelMember(User $user, Channel $channel): bool
    {
        return ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->where('joined_by', (string) $user->getKey())
            ->whereNull('deleted_at')
            ->exists();
    }

    public function viewmessage(User $user, Channel $channel): Response
    {

        if ($channel->type === 'direct') {
            return $this->isCompanyMember($channel->company, $user->id) ? Response::allow() : Response::deny('You are not member of his company.');
            // return $this->isChannelMember($user, $channel) ? Response::allow() : Response::deny('You are not member of this channel.');
        } else {

            if (! $this->isTeamMember($user, $channel->team)) {
                return Response::deny('You are not member of his team.');
            }
        }

        if (! $this->isChannelMember($user, $channel)) {
            return Response::deny('You are not member of his channel.');
        }

        return Response::allow();
    }



    public function isCompanyMember(Company $company, string $userId): bool
    {
        return in_array($userId, array_map('strval', $company->user_ids ?? []), true);

    }
}
