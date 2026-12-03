<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Team;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeamApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mongodb') {
            $this->markTestSkipped('MongoDB is required for team API integration tests in this environment.');
        }
    }

    public function test_guest_cannot_list_teams(): void
    {
        $this->getJson('/api/v1/teams')
            ->assertStatus(401);
    }

    public function test_authorized_member_can_create_team(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $company = $this->createCompany('Company One', $owner);

        $response = $this->withHeaders($this->authHeadersFor($owner))
            ->postJson('/api/v1/teams', [
                'name' => 'Product',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.team.name', 'Product')
            ->assertJsonPath('data.team.company_id', (string) $company->getKey());
    }

    public function test_non_admin_company_member_cannot_create_team(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $member = $this->createUser('Member', 'member@example.com');
        $company = $this->createCompany('Company One', $owner);
        $company->user_ids = array_values(array_unique(array_merge($company->user_ids ?? [], [(string) $member->getKey()]))) ;
        $company->save();

        $this->withHeaders($this->authHeadersFor($member))
            ->postJson('/api/v1/teams', [
                'name' => 'Product',
            ])
            ->assertStatus(403);
    }

    public function test_authorized_member_can_list_teams_with_pagination(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $company = $this->createCompany('Company One', $owner);

        Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Alpha',
        ]);

        Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Beta',
        ]);

        $this->withHeaders($this->authHeadersFor($owner))
            ->getJson('/api/v1/teams?page=1&per_page=1')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pagination.current_page', 1)
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonCount(1, 'data.teams');
    }

    public function test_cross_company_team_access_is_rejected(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $companyOne = $this->createCompany('Company One', $owner);
        $companyTwo = $this->createCompany('Company Two', $owner);
        $team = Team::create([
            'company_id' => (string) $companyTwo->getKey(),
            'name' => 'Engineering',
        ]);

        $this->withHeaders($this->authHeadersFor($owner))
            ->getJson('/api/v1/teams/'.$team->getKey())
            ->assertStatus(404);
    }

    public function test_non_member_cannot_manage_team(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $user = $this->createUser('Other', 'other@example.com');
        $company = $this->createCompany('Company One', $owner);
        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Product',
        ]);

        $this->withHeaders($this->authHeadersFor($user))
            ->getJson('/api/v1/teams/'.$team->getKey())
            ->assertStatus(403);
    }

    public function test_invalid_team_id_in_company_is_rejected(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $company = $this->createCompany('Company One', $owner);

        $this->withHeaders($this->authHeadersFor($owner))
            ->getJson('/api/v1/teams/not-a-real-team')
            ->assertStatus(404);
    }

    public function test_invalid_name_is_rejected(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $company = $this->createCompany('Company One', $owner);

        $this->withHeaders($this->authHeadersFor($owner))
            ->postJson('/api/v1/teams', [
                'name' => 'A',
            ])
            ->assertStatus(400);
    }

    public function test_owner_can_update_and_delete_team(): void
    {
        $owner = $this->createUser('Owner', 'owner@example.com');
        $company = $this->createCompany('Company One', $owner);
        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Alpha',
        ]);

        $this->withHeaders($this->authHeadersFor($owner))
            ->patchJson('/api/v1/teams/'.$team->getKey(), [
                'name' => 'Beta',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.team.name', 'Beta');

        $this->withHeaders($this->authHeadersFor($owner))
            ->deleteJson('/api/v1/teams/'.$team->getKey())
            ->assertStatus(200);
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
