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

class ChannelMembershipApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mongodb') {
            $this->markTestSkipped('MongoDB is required for channel membership API tests.');
        }
    }

    public function test_channel_members_can_be_added_one_at_a_time_or_in_bulk(): void
    {
        [$company, $team, $channel, $owner] = $this->createChannelFixture();
        $firstMember = $this->createUser('First Member');
        $secondMember = $this->createUser('Second Member');

        $company->push('user_ids', (string) $firstMember->getKey(), true);
        $company->push('user_ids', (string) $secondMember->getKey(), true);
        $team->push('user_ids', (string) $firstMember->getKey(), true);
        $team->push('user_ids', (string) $secondMember->getKey(), true);

        $this->withHeaders($this->authHeadersFor($owner))
            ->postJson($this->channelMembersUrl($company, $team, $channel), [
                'user_id' => (string) $firstMember->getKey(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.member.id', (string) $firstMember->getKey())
            ->assertJsonPath('data.member.name', 'First Member')
            ->assertJsonPath('data.member.added_by', (string) $owner->getKey());

        $this->withHeaders($this->authHeadersFor($owner))
            ->postJson($this->channelMembersUrl($company, $team, $channel), [
                'user_ids' => [
                    (string) $secondMember->getKey(),
                ],
            ])
            ->assertCreated()
            ->assertJsonCount(1, 'data.members')
            ->assertJsonPath('data.members.0.id', (string) $secondMember->getKey())
            ->assertJsonPath('data.members.0.name', 'Second Member')
            ->assertJsonPath('data.members.0.added_by', (string) $owner->getKey());

        $this->assertSame(
            3,
            ChannelMember::query()
                ->where('channel_id', (string) $channel->getKey())
                ->whereNull('deleted_at')
                ->count()
        );
    }

    public function test_available_members_excludes_active_channel_members(): void
    {
        [$company, $team, $channel, $owner] = $this->createChannelFixture();
        $activeMember = $this->createUser('Active Member');
        $availableMember = $this->createUser('Available Member');

        $company->push('user_ids', (string) $activeMember->getKey(), true);
        $company->push('user_ids', (string) $availableMember->getKey(), true);
        $team->push('user_ids', (string) $activeMember->getKey(), true);
        $team->push('user_ids', (string) $availableMember->getKey(), true);
        ChannelMember::create([
            'channel_id' => (string) $channel->getKey(),
            'added_by' => (string) $owner->getKey(),
            'joined_by' => (string) $activeMember->getKey(),
            'joined_date' => now(),
        ]);

        $response = $this->withHeaders($this->authHeadersFor($owner))
            ->getJson($this->channelUrl($company, $team, $channel).'/available-members')
            ->assertOk();

        $memberIds = collect($response->json('data.members'))->pluck('id')->all();

        $this->assertContains((string) $availableMember->getKey(), $memberIds);
        $this->assertNotContains((string) $activeMember->getKey(), $memberIds);
        $this->assertNotContains((string) $owner->getKey(), $memberIds);
    }

    public function test_channel_member_listing_returns_user_and_membership_details(): void
    {
        [$company, $team, $channel, $owner] = $this->createChannelFixture();

        $response = $this->withHeaders($this->authHeadersFor($owner))
            ->getJson($this->channelMembersUrl($company, $team, $channel))
            ->assertOk()
            ->assertJsonCount(1, 'data.members')
            ->assertJsonPath('data.members.0.id', (string) $owner->getKey())
            ->assertJsonPath('data.members.0.name', 'Owner')
            ->assertJsonPath('data.members.0.added_by', (string) $owner->getKey());

        $member = $response->json('data.members.0');

        $this->assertArrayHasKey('channel_member_id', $member);
        $this->assertArrayHasKey('joined_date', $member);
        $this->assertArrayNotHasKey('channel_id', $member);
        $this->assertArrayNotHasKey('joined_by', $member);
        $this->assertArrayNotHasKey('deleted_at', $member);
        $this->assertArrayNotHasKey('created_at', $member);
        $this->assertArrayNotHasKey('updated_at', $member);
    }

    public function test_channel_member_listing_returns_pagination_metadata(): void
    {
        [$company, $team, $channel, $owner] = $this->createChannelFixture();
        $member = $this->createUser('Second Member');
        $company->push('user_ids', (string) $member->getKey(), true);
        $team->push('user_ids', (string) $member->getKey(), true);
        ChannelMember::create([
            'channel_id' => (string) $channel->getKey(),
            'added_by' => (string) $owner->getKey(),
            'joined_by' => (string) $member->getKey(),
            'joined_date' => now(),
        ]);

        $this->withHeaders($this->authHeadersFor($owner))
            ->getJson($this->channelMembersUrl($company, $team, $channel).'?page=2&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.members')
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('pagination.has_more_pages', false);
    }

    public function test_available_members_listing_returns_pagination_metadata(): void
    {
        [$company, $team, $channel, $owner] = $this->createChannelFixture();
        $firstMember = $this->createUser('First Available');
        $secondMember = $this->createUser('Second Available');

        foreach ([$firstMember, $secondMember] as $member) {
            $company->push('user_ids', (string) $member->getKey(), true);
            $team->push('user_ids', (string) $member->getKey(), true);
        }

        $this->withHeaders($this->authHeadersFor($owner))
            ->getJson($this->channelUrl($company, $team, $channel).'/available-members?page=2&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.members')
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('pagination.has_more_pages', false);
    }

    public function test_team_channel_listing_returns_pagination_metadata(): void
    {
        [$company, $team, $channel, $owner] = $this->createChannelFixture();
        Channel::create([
            'company_id' => (string) $company->getKey(),
            'team_id' => (string) $team->getKey(),
            'creator_id' => (string) $owner->getKey(),
            'name' => 'Second Channel '.uniqid(),
            'type' => 'public',
        ]);

        $this->withHeaders($this->authHeadersFor($owner))
            ->getJson('/api/v1/'.$company->getKey().'/teams/'.$team->getKey().'/channels?page=2&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.channels')
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('pagination.has_more_pages', false);
    }

    public function test_channel_creator_can_update_message_permissions(): void
    {
        [$company, $team, $channel, $owner] = $this->createChannelFixture();
        $member = $this->createUser('Allowed Sender');
        $company->push('user_ids', (string) $member->getKey(), true);
        $team->push('user_ids', (string) $member->getKey(), true);

        $this->withHeaders($this->authHeadersFor($owner))
            ->patchJson($this->channelUrl($company, $team, $channel), [
                'message_permission' => 'creator_only',
            ])
            ->assertOk()
            ->assertJsonPath('data.channel.message_permission', 'creator_only')
            ->assertJsonPath('data.channel.allowed_sender_ids', []);

        $this->withHeaders($this->authHeadersFor($owner))
            ->postJson($this->channelMembersUrl($company, $team, $channel), [
                'user_id' => (string) $member->getKey(),
            ])
            ->assertCreated();

        $this->withHeaders($this->authHeadersFor($owner))
            ->patchJson($this->channelUrl($company, $team, $channel), [
                'message_permission' => 'selected_members',
                'allowed_sender_ids' => [(string) $member->getKey()],
            ])
            ->assertOk()
            ->assertJsonPath('data.channel.message_permission', 'selected_members')
            ->assertJsonPath('data.channel.allowed_sender_ids.0', (string) $member->getKey());
    }

    public function test_selected_senders_must_be_active_channel_members(): void
    {
        [$company, $team, $channel, $owner] = $this->createChannelFixture();
        $member = $this->createUser('Not Yet Allowed');
        $company->push('user_ids', (string) $member->getKey(), true);
        $team->push('user_ids', (string) $member->getKey(), true);

        $this->withHeaders($this->authHeadersFor($owner))
            ->patchJson($this->channelUrl($company, $team, $channel), [
                'message_permission' => 'selected_members',
                'allowed_sender_ids' => [(string) $member->getKey()],
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'All selected senders must be active members of this channel.');
    }

    /**
     * @return array{Company, Team, Channel, User}
     */
    private function createChannelFixture(): array
    {
        $owner = $this->createUser('Owner');
        $company = Company::create([
            'name' => 'Company '.uniqid(),
            'creator_id' => (string) $owner->getKey(),
            'user_ids' => [(string) $owner->getKey()],
        ]);
        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'creator_id' => (string) $owner->getKey(),
            'name' => 'Team '.uniqid(),
            'user_ids' => [(string) $owner->getKey()],
        ]);
        $channel = Channel::create([
            'company_id' => (string) $company->getKey(),
            'team_id' => (string) $team->getKey(),
            'creator_id' => (string) $owner->getKey(),
            'name' => 'Channel '.uniqid(),
            'type' => 'public',
        ]);
        ChannelMember::create([
            'channel_id' => (string) $channel->getKey(),
            'added_by' => (string) $owner->getKey(),
            'joined_by' => (string) $owner->getKey(),
            'joined_date' => now(),
        ]);

        return [$company, $team, $channel, $owner];
    }

    private function createUser(string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@example.com',
            'password' => 'Password123!',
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

    private function channelMembersUrl(Company $company, Team $team, Channel $channel): string
    {
        return $this->channelUrl($company, $team, $channel).'/members';
    }

    private function channelUrl(Company $company, Team $team, Channel $channel): string
    {
        return '/api/v1/'.$company->getKey().'/teams/'.$team->getKey().'/channels/'.$channel->getKey();
    }
}
