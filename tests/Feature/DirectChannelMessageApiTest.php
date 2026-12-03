<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Message;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DirectChannelMessageApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mongodb') {
            $this->markTestSkipped('MongoDB is required for direct channel message integration tests.');
        }
    }

    public function test_both_direct_channel_participants_can_send_and_list_messages(): void
    {
        [$company, $channel, $firstUser, $secondUser] = $this->createDirectChannelScenario();
        $base = $this->messagesUrl($company, $channel);

        $sent = $this->withHeaders($this->authHeadersFor($firstUser))
            ->postJson($base, ['body' => 'Hello from the first user'])
            ->assertCreated()
            ->assertJsonPath('data.message.sender.id', (string) $firstUser->getKey())
            ->assertJsonPath('data.message.channel_id', (string) $channel->getKey());
        $firstMessageId = $sent->json('data.message.id');

        $this->withHeaders($this->authHeadersFor($secondUser))
            ->postJson($base, ['body' => 'Hello from the second user'])
            ->assertCreated();

        $this->withHeaders($this->authHeadersFor($secondUser))
            ->getJson($base.'?page=1&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonPath('data.pagination.total', 2);

        $this->assertSame(
            (string) $firstUser->getKey(),
            (string) Message::query()->findOrFail($firstMessageId)->user_id
        );
    }

    public function test_new_direct_message_makes_hidden_chat_visible_to_both_participants(): void
    {
        [$company, $channel, $firstUser, $secondUser] = $this->createDirectChannelScenario();
        $listUrl = '/api/v1/'.$company->getKey().'/direct-channels';

        $this->withHeaders($this->authHeadersFor($firstUser))
            ->patchJson($listUrl.'/'.$channel->getKey().'/recent', ['is_recent' => false])
            ->assertOk();
        $this->withHeaders($this->authHeadersFor($secondUser))
            ->patchJson($listUrl.'/'.$channel->getKey().'/recent', ['is_recent' => false])
            ->assertOk();

        $this->withHeaders($this->authHeadersFor($firstUser))
            ->postJson($this->messagesUrl($company, $channel), ['body' => 'A new message'])
            ->assertCreated();

        foreach ([$firstUser, $secondUser] as $participant) {
            $this->withHeaders($this->authHeadersFor($participant))
                ->getJson($listUrl)
                ->assertOk()
                ->assertJsonCount(1, 'data.channels')
                ->assertJsonPath('data.channels.0.id', (string) $channel->getKey())
                ->assertJsonPath('data.channels.0.is_recent', true);
        }
    }

    public function test_sender_can_edit_and_soft_delete_own_message(): void
    {
        [$company, $channel, $firstUser] = $this->createDirectChannelScenario();
        $base = $this->messagesUrl($company, $channel);
        $headers = $this->authHeadersFor($firstUser);

        $messageId = $this->withHeaders($headers)
            ->postJson($base, ['body' => 'Original message'])
            ->assertCreated()
            ->json('data.message.id');

        $this->withHeaders($headers)
            ->patchJson($base.'/'.$messageId, ['body' => 'Edited message'])
            ->assertOk()
            ->assertJsonPath('data.message.body', 'Edited message')
            ->assertJsonPath('data.message.sender.id', (string) $firstUser->getKey());

        $this->withHeaders($headers)
            ->deleteJson($base.'/'.$messageId)
            ->assertOk()
            ->assertJsonPath('data.message.is_deleted', true)
            ->assertJsonPath('data.message.placeholder', 'This message was deleted.');
    }

    public function test_non_participant_cannot_access_direct_channel_messages(): void
    {
        [$company, $channel, , , $outsider] = $this->createDirectChannelScenario();

        $this->withHeaders($this->authHeadersFor($outsider))
            ->getJson($this->messagesUrl($company, $channel))
            ->assertForbidden();

        $this->withHeaders($this->authHeadersFor($outsider))
            ->postJson($this->messagesUrl($company, $channel), ['body' => 'Should be denied'])
            ->assertForbidden();
    }

    public function test_message_mutations_require_matching_company_channel_and_author(): void
    {
        [$company, $channel, $firstUser, $secondUser] = $this->createDirectChannelScenario();
        [$otherCompany, $otherChannel] = $this->createDirectChannelScenario($firstUser, $secondUser);
        $base = $this->messagesUrl($company, $channel);
        $messageId = $this->withHeaders($this->authHeadersFor($firstUser))
            ->postJson($base, ['body' => 'First user message'])
            ->assertCreated()
            ->json('data.message.id');

        $this->withHeaders($this->authHeadersFor($secondUser))
            ->patchJson($base.'/'.$messageId, ['body' => 'Not the author'])
            ->assertForbidden();

        $this->withHeaders($this->authHeadersFor($secondUser))
            ->deleteJson($base.'/'.$messageId)
            ->assertForbidden();

        $this->withHeaders($this->authHeadersFor($firstUser))
            ->patchJson($this->messagesUrl($otherCompany, $otherChannel).'/'.$messageId, ['body' => 'Wrong channel'])
            ->assertNotFound();

        $this->withHeaders($this->authHeadersFor($firstUser))
            ->getJson($this->messagesUrl($otherCompany, $channel))
            ->assertNotFound();
    }

    private function createDirectChannelScenario(?User $firstUser = null, ?User $secondUser = null): array
    {
        $firstUser ??= $this->createUser('First Participant', uniqid('first-', true).'@example.com');
        $secondUser ??= $this->createUser('Second Participant', uniqid('second-', true).'@example.com');

        $company = Company::create([
            'name' => uniqid('DM Company ', true),
            'creator_id' => (string) $firstUser->getKey(),
            'user_ids' => [(string) $firstUser->getKey(), (string) $secondUser->getKey()],
        ]);
        $channel = Channel::create([
            'company_id' => (string) $company->getKey(),
            'team_id' => null,
            'creator_id' => (string) $firstUser->getKey(),
            'name' => null,
            'type' => 'direct',
            'direct_key' => uniqid('direct-', true),
        ]);

        foreach ([$firstUser, $secondUser] as $participant) {
            ChannelMember::create([
                'channel_id' => (string) $channel->getKey(),
                'added_by' => (string) $firstUser->getKey(),
                'joined_by' => (string) $participant->getKey(),
                'joined_date' => now(),
            ]);
        }

        $outsider = $this->createUser('Outsider', uniqid('outsider-', true).'@example.com');

        return [$company, $channel, $firstUser, $secondUser, $outsider];
    }

    private function createUser(string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('Password123!'),
        ]);
    }

    private function messagesUrl(Company $company, Channel $channel): string
    {
        return '/api/v1/'.$company->getKey().'/direct-channels/'.$channel->getKey().'/messages';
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
