<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeamMembershipApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mongodb') {
            $this->markTestSkipped('MongoDB is required for team membership API integration tests in this environment.');
        }
    }

    public function test_company_owner_can_add_and_list_team_members(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $member = $this->createUser('Member', 'member@example.com');
        $company = $this->createCompany('Company One', $owner);
        $company->user_ids = array_values(array_unique(array_merge($company->user_ids ?? [], [(string) $member->getKey()]))) ;
        $company->save();

        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Engineering',
        ]);

        $this->withHeaders($this->authHeadersFor($owner))
            ->postJson('/api/v1/teams/'.$team->getKey().'/members', [
                'user_id' => (string) $member->getKey(),
                'role' => 'member',
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.member.user_id', (string) $member->getKey());

        $this->withHeaders($this->authHeadersFor($owner))
            ->getJson('/api/v1/teams/'.$team->getKey().'/members')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.members');
    }

    public function test_user_not_in_company_cannot_be_added_to_team(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $outsider = $this->createUser('Outsider', 'outsider@example.com');
        $company = $this->createCompany('Company One', $owner);
        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Engineering',
        ]);

        $this->withHeaders($this->authHeadersFor($owner))
            ->postJson('/api/v1/teams/'.$team->getKey().'/members', [
                'user_id' => (string) $outsider->getKey(),
                'role' => 'member',
            ])
            ->assertStatus(409);
    }

    public function test_duplicate_membership_is_rejected(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $member = $this->createUser('Member', 'member@example.com');
        $company = $this->createCompany('Company One', $owner);
        $company->user_ids = array_values(array_unique(array_merge($company->user_ids ?? [], [(string) $member->getKey()]))) ;
        $company->save();

        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Engineering',
        ]);

        $this->withHeaders($this->authHeadersFor($owner))
            ->postJson('/api/v1/teams/'.$team->getKey().'/members', [
                'user_id' => (string) $member->getKey(),
                'role' => 'member',
            ])
            ->assertStatus(201);

        $this->withHeaders($this->authHeadersFor($owner))
            ->postJson('/api/v1/teams/'.$team->getKey().'/members', [
                'user_id' => (string) $member->getKey(),
                'role' => 'member',
            ])
            ->assertStatus(409);
    }

    public function test_removing_missing_team_membership_returns_not_found(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $company = $this->createCompany('Company One', $owner);
        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Engineering',
        ]);
        $outsider = $this->createUser('Outsider', 'outsider@example.com');

        $this->withHeaders($this->authHeadersFor($owner))
            ->deleteJson('/api/v1/teams/'.$team->getKey().'/members/'.$outsider->getKey())
            ->assertStatus(404);
    }

    public function test_team_admin_cannot_manage_team_members(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $admin = $this->createUser('Admin', 'admin@example.com');
        $member = $this->createUser('Member', 'member@example.com');
        $company = $this->createCompany('Company One', $owner);
        $company->user_ids = array_values(array_unique(array_merge($company->user_ids ?? [], [(string) $admin->getKey(), (string) $member->getKey()]))) ;
        $company->save();

        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Engineering',
        ]);

        TeamMember::create([
            'team_id' => (string) $team->getKey(),
            'user_id' => (string) $admin->getKey(),
            'role' => 'admin',
        ]);

        $this->withHeaders($this->authHeadersFor($admin))
            ->postJson('/api/v1/teams/'.$team->getKey().'/members', [
                'user_id' => (string) $member->getKey(),
                'role' => 'member',
            ])
            ->assertStatus(403);

        $this->withHeaders($this->authHeadersFor($admin))
            ->deleteJson('/api/v1/teams/'.$team->getKey().'/members/'.$member->getKey())
            ->assertStatus(403);
    }

    public function test_non_admin_company_member_cannot_manage_team_members(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $member = $this->createUser('Member', 'member@example.com');
        $company = $this->createCompany('Company One', $owner);
        $company->user_ids = array_values(array_unique(array_merge($company->user_ids ?? [], [(string) $member->getKey()]))) ;
        $company->save();

        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Engineering',
        ]);

        $this->withHeaders($this->authHeadersFor($member))
            ->postJson('/api/v1/teams/'.$team->getKey().'/members', [
                'user_id' => (string) $owner->getKey(),
                'role' => 'member',
            ])
            ->assertStatus(403);

        $this->withHeaders($this->authHeadersFor($member))
            ->deleteJson('/api/v1/teams/'.$team->getKey().'/members/'.$owner->getKey())
            ->assertStatus(403);
    }

    protected function createUser(string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'role' => 'member',
            'password' => bcrypt('Password123!'),
        ]);
    }

    protected function createCompany(string $name, ?User $owner = null): Company
    {
        $owner ??= $this->createUser('Owner', 'company-owner@example.com');

        return Company::create([
            'name' => $name,
            'creator_id' => (string) $owner->getKey(),
            'user_ids' => [(string) $owner->getKey()],
            'deleted_at' => null,
        ]);
    }

    protected function authHeadersFor(User $user): array
    {
        $token = UserToken::generatePlainTextToken();
        UserToken::create([
            'user_id' => (string) $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        return ['AuthorizationKey' => $token];
    }
}
