<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Team;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DirectChannelApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mongodb') {
            $this->markTestSkipped('MongoDB is required for direct channel API integration tests.');
        }
    }

    public function test_company_members_can_create_and_retrieve_direct_channel_across_teams(): void
    {
        $actor = $this->createUser('Actor', 'actor@example.com');
        $otherUser = $this->createUser('Other User', 'other@example.com');
        $otherUser->status_mode = 'away';
        $otherUser->custom_status = [
            'emoji' => '🎧',
            'text' => 'Heads down',
            'expires_at' => null,
        ];
        $otherUser->save();
        $outsider = $this->createUser('Outsider', 'outsider@example.com');
        $company = $this->createCompany('Company One', [$actor, $otherUser]);

        Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Actor Team',
            'user_ids' => [(string) $actor->getKey()],
        ]);
        Team::create([
            'company_id' => (string) $company->getKey(),
            'name' => 'Other Team',
            'user_ids' => [(string) $otherUser->getKey()],
        ]);

        $createResponse = $this->withHeaders($this->authHeadersFor($actor))
            ->postJson('/api/v1/'.$company->getKey().'/direct-channels', [
                'user_id' => (string) $otherUser->getKey(),
            ]);
        $createResponse
            ->assertStatus(201)
            ->assertJsonPath('data.channel.company_id', (string) $company->getKey())
            ->assertJsonPath('data.channel.team_id', null)
            ->assertJsonPath('data.channel.type', 'direct')
            ->assertJsonPath('data.channel.description', 'Other User')
            ->assertJsonPath('data.channel.is_recent', true)
            ->assertJsonPath('data.channel.other_user.presence', 'away')
            ->assertJsonPath('data.channel.other_user.custom_status.text', 'Heads down');

        $channelId = $createResponse->json('data.channel.id');

        $this->assertSame(
            2,
            ChannelMember::query()->where('channel_id', $channelId)->count()
        );
        $this->assertSame(
            2,
            ChannelMember::query()
                ->where('channel_id', $channelId)
                ->where('is_recent', true)
                ->count()
        );

        $anotherUser = $this->createUser('Another User', 'another@example.com');
        $company->push('user_ids', (string) $anotherUser->getKey(), true);
        $anotherChannel = Channel::create([
            'company_id' => (string) $company->getKey(),
            'team_id' => null,
            'creator_id' => (string) $otherUser->getKey(),
            'name' => null,
            'type' => 'direct',
            'description' => null,
            'direct_key' => 'another-direct-key',
        ]);
        ChannelMember::create([
            'channel_id' => (string) $anotherChannel->getKey(),
            'added_by' => (string) $otherUser->getKey(),
            'joined_by' => (string) $otherUser->getKey(),
            'joined_date' => now(),
        ]);
        ChannelMember::create([
            'channel_id' => (string) $anotherChannel->getKey(),
            'added_by' => (string) $otherUser->getKey(),
            'joined_by' => (string) $anotherUser->getKey(),
            'joined_date' => now(),
        ]);

        $this->withHeaders($this->authHeadersFor($actor))
            ->getJson('/api/v1/'.$company->getKey().'/direct-channels')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.channels')
            ->assertJsonPath('data.channels.0.id', $channelId)
            ->assertJsonPath('data.channels.0.other_user.presence', 'away')
            ->assertJsonPath('data.channels.0.other_user.custom_status.text', 'Heads down')
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 15)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('pagination.has_more_pages', false);

        $this->withHeaders($this->authHeadersFor($otherUser))
            ->getJson('/api/v1/'.$company->getKey().'/direct-channels/'.$channelId)
            ->assertStatus(200)
            ->assertJsonPath('data.channel.description', 'Actor')
            ->assertJsonPath('data.channel.other_user.id', (string) $actor->getKey())
            ->assertJsonPath('data.channel.other_user.presence', 'online');

        $this->withHeaders($this->authHeadersFor($otherUser))
            ->postJson('/api/v1/'.$company->getKey().'/direct-channels', [
                'user_id' => (string) $actor->getKey(),
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.channel.id', $channelId);

        $this->withHeaders($this->authHeadersFor($outsider))
            ->getJson('/api/v1/'.$company->getKey().'/direct-channels/'.$channelId)
            ->assertStatus(403);

        $this->assertSame(
            2,
            Channel::query()
                ->where('company_id', (string) $company->getKey())
                ->where('type', 'direct')
                ->count()
        );
    }

    public function test_user_outside_company_cannot_start_direct_channel(): void
    {
        $actor = $this->createUser('Actor', 'actor@example.com');
        $outsider = $this->createUser('Outsider', 'outsider@example.com');
        $company = $this->createCompany('Company One', [$actor]);

        $this->withHeaders($this->authHeadersFor($actor))
            ->postJson('/api/v1/'.$company->getKey().'/direct-channels', [
                'user_id' => (string) $outsider->getKey(),
            ])
            ->assertStatus(403);

        $this->withHeaders($this->authHeadersFor($actor))
            ->postJson('/api/v1/'.$company->getKey().'/direct-channels', [
                'user_id' => (string) $actor->getKey(),
            ])
            ->assertStatus(400);

        $this->withHeaders($this->authHeadersFor($outsider))
            ->getJson('/api/v1/'.$company->getKey().'/direct-channels')
            ->assertStatus(403);
    }

    public function test_company_member_with_no_direct_channels_gets_empty_list(): void
    {
        $user = $this->createUser('User', 'user@example.com');
        $company = $this->createCompany('Company One', [$user]);

        $this->withHeaders($this->authHeadersFor($user))
            ->getJson('/api/v1/'.$company->getKey().'/direct-channels')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data.channels')
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 15)
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('pagination.has_more_pages', false);
    }

    public function test_hiding_a_direct_channel_only_hides_it_for_that_user_and_can_be_reversed(): void
    {
        $firstUser = $this->createUser('First User', 'first@example.com');
        $secondUser = $this->createUser('Second User', 'second@example.com');
        $company = $this->createCompany('Company', [$firstUser, $secondUser]);
        $channel = app(\App\Services\ChannelService::class)
            ->createOrFindDirect($firstUser, $secondUser, $company)['channel'];
        $listUrl = '/api/v1/'.$company->getKey().'/direct-channels';
        $visibilityUrl = $listUrl.'/'.$channel->getKey().'/recent';

        $this->withHeaders($this->authHeadersFor($firstUser))
            ->patchJson($visibilityUrl, ['is_recent' => false])
            ->assertOk()
            ->assertJsonPath('data.is_recent', false);

        $this->withHeaders($this->authHeadersFor($firstUser))
            ->getJson($listUrl)
            ->assertOk()
            ->assertJsonCount(0, 'data.channels');

        $this->withHeaders($this->authHeadersFor($secondUser))
            ->getJson($listUrl)
            ->assertOk()
            ->assertJsonCount(1, 'data.channels')
            ->assertJsonPath('data.channels.0.is_recent', true);

        $this->withHeaders($this->authHeadersFor($firstUser))
            ->patchJson($visibilityUrl, ['is_recent' => true])
            ->assertOk()
            ->assertJsonPath('data.is_recent', true);

        $this->withHeaders($this->authHeadersFor($firstUser))
            ->getJson($listUrl)
            ->assertOk()
            ->assertJsonCount(1, 'data.channels')
            ->assertJsonPath('data.channels.0.is_recent', true);
    }

    public function test_non_member_cannot_change_direct_channel_visibility(): void
    {
        $firstUser = $this->createUser('First User', 'first@example.com');
        $secondUser = $this->createUser('Second User', 'second@example.com');
        $outsider = $this->createUser('Outsider', 'outsider@example.com');
        $company = $this->createCompany('Company', [$firstUser, $secondUser]);
        $channel = app(\App\Services\ChannelService::class)
            ->createOrFindDirect($firstUser, $secondUser, $company)['channel'];

        $this->withHeaders($this->authHeadersFor($outsider))
            ->patchJson(
                '/api/v1/'.$company->getKey().'/direct-channels/'.$channel->getKey().'/recent',
                ['is_recent' => false]
            )
            ->assertForbidden();
    }

    private function createUser(string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('Password123!'),
        ]);
    }

    /**
     * @param  list<User>  $users
     */
    private function createCompany(string $name, array $users): Company
    {
        return Company::create([
            'name' => $name,
            'creator_id' => (string) $users[0]->getKey(),
            'user_ids' => array_map(
                static fn (User $user): string => (string) $user->getKey(),
                $users
            ),
        ]);
    }

    private function authHeadersFor(User $user): array
    {
        $token = UserToken::generatePlainTextToken();
        UserToken::create([
            'user_id' => (string) $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        return ['Authorization' => 'Bearer '.$token];
    }
}
