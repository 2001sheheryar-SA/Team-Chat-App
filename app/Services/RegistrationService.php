<?php

namespace App\Services;

use App\Exceptions\InvalidCredentialsException;
use App\Models\Company;
use App\Models\EmailInvitation;
use App\Models\Team;
use App\Models\User;
use App\Models\UserRoles;
use App\Models\UserToken;

class RegistrationService
{
    public function __construct(
        private TeamService $teamService,
        private ChannelService $channelService,
    ) {}

    /**
     * Register a new user and provision their default company, team,
     * and channel, all inside a single database transaction, then
     * issue an authentication token.
     *
     * @return array{user: User, token: UserToken}
     */
    public function register(array $data, string $token = ''): array
    {
        $user = $this->createUser($data);

        [$company, $role] = empty($token)
            ? $this->handleNewCompanyRegistration($user, $data['company'])
            : $this->handleInvitationRegistration($user, $token);

        UserRoles::create([
            'user_id' => $user->id,
            'company_id' => $company->id,
            'roles' => $role,
        ]);

        $user->refresh();

        return ['user' => $user, 'companyname' => $company->name];

    }

    private function createUser(array $data): User
    {
        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'company_ids' => [],
            'email_verified_at' => null,
            'password' => $data['password'],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'file_path' => null,
            'profile_pic' => null,
            'mime_type' => null,
            'file_size' => null,
            'created_at' => now(),
        ]);
    }

    /**
     * Handle registration for a new company (Admin role).
     */
    private function handleNewCompanyRegistration(User $user, string $companyName): array
    {
        $company = Company::create([
            'name' => $companyName,
            'creator_id' => $user->id,
            'user_ids' => [$user->id],
            'deleted_at' => null,
        ]);

        $user->update(['company_ids' => [$company->id]]);

        $team = $this->teamService->create($company, $user, ['name' => 'General Team']);
        $this->channelService->ensureAnnouncementChannel($team, $user);

        return [$company, 'admin'];
    }

    /**
     * Handle registration via an email invitation token (Member role).
     */
    private function handleInvitationRegistration(User $user, string $token): array
    {
        $inviteToken = EmailInvitation::where('token', $token)->firstOrFail();

        if (! $inviteToken->isCompanyInvitation()) {
            throw new InvalidCredentialsException('This token is not a company invitation.');
        }

        $company = Company::findOrFail($inviteToken->company_id);
        $inviter = User::findOrFail($inviteToken->user_id);

        $team = $this->findGeneralTeam($inviteToken->company_id);

        $this->provisionInvitedUser($user, $company, $team, $inviter);
        $inviteToken->update(['expires_at' => now()]);

        return [$company, 'member'];
    }

    public function login(User $user, string $token)
    {
        $inviteToken = EmailInvitation::where('token', $token)->firstOrFail();

        if (! $inviteToken->isCompanyInvitation()) {
            throw new InvalidCredentialsException('This token is not a company invitation.');
        }

        $company = Company::findOrFail($inviteToken->company_id);
        $team = $this->findGeneralTeam($inviteToken->company_id);
        $inviter = User::findOrFail($inviteToken->user_id);

        $wasCompanyMember = in_array(
            (string) $user->getKey(),
            array_map('strval', $company->user_ids ?? []),
            true
        );

        $this->provisionInvitedUser($user, $company, $team, $inviter);
        $inviteToken->update(['expires_at' => now()]);

        if (! $wasCompanyMember) {
            UserRoles::create([
                'user_id' => $user->id,
                'company_id' => $company->id,
                'roles' => 'member',
            ]);
        }
    }

    private function findGeneralTeam(string $companyId): Team
    {
        return Team::where('company_id', $companyId)
            ->where(function ($query): void {
                $query->where('name', 'General Team')
                    ->orWhere('name', 'general team');
            })
            ->firstOrFail();
    }

    private function provisionInvitedUser(
        User $user,
        Company $company,
        Team $team,
        User $inviter,
    ): void {
        $userId = (string) $user->getKey();
        $companyId = (string) $company->getKey();
        $teamId = (string) $team->getKey();

        if (! in_array($userId, array_map('strval', $company->user_ids ?? []), true)) {
            $company->push('user_ids', $userId, true);
        }

        if (! in_array($companyId, array_map('strval', $user->company_ids ?? []), true)) {
            $user->push('company_ids', $companyId, true);
        }

        $user->update(['email_verified_at' => now()]);

        if (! in_array($userId, array_map('strval', $team->user_ids ?? []), true)) {
            $team->push('user_ids', $userId, true);
            $this->teamService->addmember($teamId, (string) $inviter->getKey(), $userId);
        }

        $channel = $this->channelService->ensureAnnouncementChannel(
            $team,
            User::findOrFail($team->creator_id),
        );
        $this->channelService->ensureMembership($channel, $user, $inviter);
    }
}
