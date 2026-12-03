<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\ChannelReadPosition;
use App\Models\Company;
use App\Models\Message;
use App\Models\MessageForward;
use App\Models\MessageReaction;
use App\Models\PinnedMessage;
use App\Models\SavedMessage;
use App\Models\Team;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ChannelMessageApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mongodb') {
            $this->markTestSkipped('MongoDB is required for channel message integration tests.');
        }
    }

    public function test_message_can_be_forwarded_to_channel_members(): void
    {
            [$company, $team, $channel, $sender] = $this->createChannelScenario();
            [$recipient, $anotherRecipient] = $this->createChannelRecipients($company, $team, $channel, $sender);
            $headers = $this->authHeadersFor($sender);
            $base = "/api/v1/{$company->getKey()}/teams/{$team->getKey()}/channels/{$channel->getKey()}";
            $messageId = $this->sendMessage($headers, $base, 'Forward this message')->json('data.message.id');

            $response = $this->withHeaders($headers)->postJson(
                $base.'/messages/'.$messageId.'/forward',
                ['user_ids' => [(string) $recipient->getKey(), (string) $anotherRecipient->getKey()]]
            );

            $response->assertCreated()
                ->assertJsonPath('data.message_id', $messageId)
                ->assertJsonStructure(['data' => ['forwarded_message_id']])
                ->assertJsonPath('data.forwarded_count', 2);
            $this->assertSame(2, MessageForward::query()->where('message_id', $messageId)->count());

            $forwardedCopy = Message::findOrFail($response->json('data.forwarded_message_id'));
            $this->assertTrue((bool) $forwardedCopy->is_forwarded);
            $this->assertSame((string) $sender->getKey(), (string) $forwardedCopy->forwarded_by);
            $this->assertEqualsCanonicalizing(
                [(string) $recipient->getKey(), (string) $anotherRecipient->getKey()],
                array_map('strval', $forwardedCopy->recipient_user_ids)
            );
    }

    public function test_member_can_send_history_edit_react_and_soft_delete_message(): void
    {
        [$company, $team, $channel, $user] = $this->createChannelScenario();
        $headers = $this->authHeadersFor($user);
        $base = "/api/v1/{$company->getKey()}/teams/{$team->getKey()}/channels/{$channel->getKey()}";

        $sent = $this->withHeaders($headers)->postJson($base.'/messages', ['body' => 'Hello team']);
        $sent->assertStatus(201)->assertJsonPath('data.message.body', 'Hello team');
        $messageId = $sent->json('data.message.id');

        $important = $this->withHeaders($headers)->postJson($base.'/messages', [
            'body' => 'Important team message',
            'is_important' => true,
        ]);
        $important->assertStatus(201)
            ->assertJsonPath('data.message.is_important', true);
        $this->assertTrue((bool) Message::find($important->json('data.message.id'))->is_important);

        $this->withHeaders($headers)->getJson($base.'/messages?limit=20')
            ->assertOk()
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonFragment(['id' => $messageId]);

        $this->withHeaders($headers)->patchJson($base.'/messages/'.$messageId, ['body' => 'Updated hello'])
            ->assertOk()
            ->assertJsonPath('data.message.body', 'Updated hello');

        $reaction = $this->withHeaders($headers)->putJson($base.'/messages/'.$messageId.'/reactions', ['emoji' => '👍']);
        $reaction->assertOk();
        $this->assertSame(1, MessageReaction::query()->where('message_id', $messageId)->where('emoji', '👍')->count());

        $this->withHeaders($headers)->putJson($base.'/messages/'.$messageId.'/reactions', ['emoji' => '👍'])
            ->assertOk();
        $this->assertSame(1, MessageReaction::query()->where('message_id', $messageId)->where('emoji', '👍')->count());

        $this->withHeaders($headers)->deleteJson($base.'/messages/'.$messageId.'/reactions/%F0%9F%91%8D')
            ->assertOk();
        $this->assertSame(0, MessageReaction::query()->where('message_id', $messageId)->where('emoji', '👍')->count());

        $this->withHeaders($headers)->deleteJson($base.'/messages/'.$messageId)
            ->assertOk()
            ->assertJsonPath('data.message.is_deleted', true)
            ->assertJsonPath('data.message.placeholder', 'This message was deleted.')
            ->assertJsonMissing(['body' => 'Updated hello']);
    }

    public function test_cursor_history_and_replies_are_supported(): void
    {
        [$company, $team, $channel, $user] = $this->createChannelScenario();
        $headers = $this->authHeadersFor($user);
        $base = "/api/v1/{$company->getKey()}/teams/{$team->getKey()}/channels/{$channel->getKey()}";

        $parentId = $this->sendMessage($headers, $base, 'Parent')->json('data.message.id');
        $secondId = $this->sendMessage($headers, $base, 'Second')->json('data.message.id');

        $this->withHeaders($headers)->getJson($base.'/messages?limit=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonPath('meta.has_more', true);

        $this->withHeaders($headers)->getJson($base.'/messages?before='.$secondId.'&limit=20')
            ->assertOk()
            ->assertJsonPath('data.messages.0.id', $parentId);

        $replyId = $this->withHeaders($headers)
            ->postJson($base.'/messages/'.$parentId.'/replies', ['body' => 'Thread reply'])
            ->assertCreated()
            ->json('data.message.id');

        $this->withHeaders($headers)->getJson($base.'/messages/'.$parentId.'/replies')
            ->assertOk()
            ->assertJsonCount(1, 'data.replies')
            ->assertJsonPath('data.replies.0.id', $replyId)
            ->assertJsonPath('data.replies.0.parent_id', $parentId);
    }

    public function test_distinct_reactions_pin_save_unread_and_read_position_are_supported(): void
    {
        [$company, $team, $channel, $user] = $this->createChannelScenario();
        $headers = $this->authHeadersFor($user);
        $base = "/api/v1/{$company->getKey()}/teams/{$team->getKey()}/channels/{$channel->getKey()}";
        $messageId = $this->sendMessage($headers, $base, 'Status message')->json('data.message.id');

        $this->withHeaders($headers)->putJson($base.'/messages/'.$messageId.'/reactions', ['emoji' => '👍'])->assertOk();
        $this->withHeaders($headers)->putJson($base.'/messages/'.$messageId.'/reactions', ['emoji' => '❤️'])->assertOk();
        $this->withHeaders($headers)->putJson($base.'/messages/'.$messageId.'/reactions', ['emoji' => '👍'])->assertOk();
        $this->assertSame(2, MessageReaction::query()->where('message_id', $messageId)->where('user_id', (string) $user->getKey())->count());

        $this->withHeaders($headers)->postJson($base.'/messages/'.$messageId.'/pin')->assertCreated();
        $this->assertSame(1, PinnedMessage::query()->where('message_id', $messageId)->count());
        $this->withHeaders($headers)->deleteJson($base.'/messages/'.$messageId.'/pin')->assertOk();
        $this->assertSame(0, PinnedMessage::query()->where('message_id', $messageId)->count());

        $this->withHeaders($headers)->postJson($base.'/messages/'.$messageId.'/save')->assertCreated();
        $this->assertSame(1, SavedMessage::query()->where('message_id', $messageId)->where('user_id', (string) $user->getKey())->count());
        $this->withHeaders($headers)->deleteJson($base.'/messages/'.$messageId.'/save')->assertOk();
        $this->assertSame(0, SavedMessage::query()->where('message_id', $messageId)->count());

        $this->withHeaders($headers)->postJson($base.'/read', ['last_read_message_id' => $messageId])->assertOk();
        $this->assertSame(1, ChannelReadPosition::query()->where('channel_id', (string) $channel->getKey())->where('user_id', (string) $user->getKey())->count());
        $this->withHeaders($headers)->getJson($base.'/unread-count')->assertOk()->assertJsonPath('data.unread_count', 0);
    }

    public function test_attachment_upload_is_authorized_by_channel_download(): void
    {
        [$company, $team, $channel, $user] = $this->createChannelScenario();
        $headers = $this->authHeadersFor($user);
        $base = "/api/v1/{$company->getKey()}/teams/{$team->getKey()}/channels/{$channel->getKey()}";

        $response = $this->withHeaders($headers)->post($base.'/messages', [
            'body' => 'File attached',
            'attachments' => [UploadedFile::fake()->create('notes.txt', 2, 'text/plain')],
        ]);
        $response->assertCreated();
        $messageId = $response->json('data.message.id');
        $attachmentId = $response->json('data.message.attachments.0.id');

        $this->withHeaders($headers)->get($base.'/messages/'.$messageId.'/attachments/'.$attachmentId)->assertOk();

        $outsider = User::create([
            'name' => 'Attachment Outsider',
            'email' => 'attachment-outsider@example.com',
            'password' => bcrypt('Password123!'),
        ]);
        $this->withHeaders($this->authHeadersFor($outsider))
            ->get($base.'/messages/'.$messageId.'/attachments/'.$attachmentId)
            ->assertForbidden();
    }

    public function test_private_link_preview_url_is_rejected_before_fetch(): void
    {
        [$company, $team, $channel, $user] = $this->createChannelScenario();
        $headers = $this->authHeadersFor($user);
        $base = "/api/v1/{$company->getKey()}/teams/{$team->getKey()}/channels/{$channel->getKey()}/messages/link-preview";

        $this->withHeaders($headers)->postJson($base, ['url' => 'http://127.0.0.1/private'])
            ->assertStatus(400);
    }

    public function test_non_member_cannot_send_message(): void
    {
        [$company, $team, $channel] = $this->createChannelScenario(false);
        $outsider = User::create([
            'name' => 'Outsider',
            'email' => 'message-outsider@example.com',
            'password' => bcrypt('Password123!'),
        ]);
        $base = "/api/v1/{$company->getKey()}/teams/{$team->getKey()}/channels/{$channel->getKey()}";

        $this->withHeaders($this->authHeadersFor($outsider))
            ->postJson($base.'/messages', ['body' => 'Forbidden'])
            ->assertForbidden();
    }

    private function sendMessage(array $headers, string $base, string $body): TestResponse
    {
        return $this->withHeaders($headers)->postJson($base.'/messages', ['body' => $body])->assertCreated();
    }

    private function createChannelRecipients(Company $company, Team $team, Channel $channel, User $sender): array
    {
        $recipients = [];

        foreach ([0, 1] as $index) {
            $recipient = User::create([
                'name' => 'Forward Recipient '.$index,
                'email' => uniqid('forward-recipient-'.$index.'-', true).'@example.com',
                'password' => bcrypt('Password123!'),
            ]);
            $company->push('user_ids', (string) $recipient->getKey(), true);
            $team->push('user_ids', (string) $recipient->getKey(), true);
            ChannelMember::create([
                'channel_id' => (string) $channel->getKey(),
                'added_by' => (string) $sender->getKey(),
                'joined_by' => (string) $recipient->getKey(),
                'joined_date' => now(),
            ]);
            $recipients[] = $recipient;
        }

        return $recipients;
    }

    private function createChannelScenario(bool $addMember = true): array
    {
        $user = User::create([
            'name' => 'Message Member',
            'email' => uniqid('message-member-', true).'@example.com',
            'password' => bcrypt('Password123!'),
        ]);
        $company = Company::create([
            'name' => uniqid('Message Company ', true),
            'creator_id' => (string) $user->getKey(),
            'user_ids' => [(string) $user->getKey()],
        ]);
        $team = Team::create([
            'company_id' => (string) $company->getKey(),
            'creator_id' => (string) $user->getKey(),
            'name' => uniqid('Message Team ', true),
            'user_ids' => [(string) $user->getKey()],
        ]);
        $channel = Channel::create([
            'company_id' => (string) $company->getKey(),
            'team_id' => (string) $team->getKey(),
            'creator_id' => (string) $user->getKey(),
            'name' => 'general',
            'type' => 'public',
        ]);

        if ($addMember) {
            ChannelMember::create([
                'channel_id' => (string) $channel->getKey(),
                'added_by' => (string) $user->getKey(),
                'joined_by' => (string) $user->getKey(),
                'joined_date' => now(),
            ]);
        }

        return [$company, $team, $channel, $user];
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
