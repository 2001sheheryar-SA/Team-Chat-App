<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Message;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Str;
use Throwable;

class MessageNotifier
{
    /**
     * Creates notifications for a new message or reply:
     *   direct message -> "direct_message" for the other person
     *   channel        -> "reply" for the author of the parent, "mention" for mentioned people
     * A failure here never stops the message from being sent.
     */
    public function notify(Message $message, Channel $channel, ?Message $parent = null): void
    {
        try {
            $senderId = (string) $message->user_id;
            $channelId = (string) $channel->getKey();

            $memberIds = ChannelMember::where('channel_id', $channelId)
                ->pluck('joined_by')
                ->map(fn ($id) => (string) $id)
                ->unique()
                ->all();

            $recipients = $this->recipients($message, $channel, $parent, $senderId, $memberIds);

            if ($recipients === []) {
                return;
            }

            // Skip people who muted this channel.
            $mutedIds = User::whereIn('_id', array_map('strval', array_keys($recipients)))->get()
                ->filter(fn ($user) => in_array(
                    $channelId,
                    array_map('strval', data_get($user->notification_prefs, 'muted_channel_ids', [])),
                    true
                ))
                ->map(fn ($user) => (string) $user->getKey())
                ->all();

            $data = [
                'message_id' => (string) $message->getKey(),
                'parent_id' => $message->parent_id ? (string) $message->parent_id : null,
                'channel_id' => $channelId,
                'company_id' => (string) $channel->company_id,
                'team_id' => $channel->team_id ? (string) $channel->team_id : null,
                'sender_id' => $senderId,
                'preview' => Str::limit((string) $message->body, 100),
            ];

            foreach ($recipients as $userId => $type) {
                $userId = (string) $userId;

                if (in_array($userId, $mutedIds, true)) {
                    continue;
                }

                if ($type === 'direct_message') {
                    $this->upsertDirect($userId, $channelId, $data);
                    continue;
                }

                Notification::create([
                    'user_id' => $userId,
                    'type' => $type,
                    'data' => $data,
                    'read_at' => null,
                ]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  array<int, string>  $memberIds
     * @return array<string, string>  user id => notification type
     */
    private function recipients(Message $message, Channel $channel, ?Message $parent, string $senderId, array $memberIds): array
    {
        $recipients = [];

        if ($channel->type === 'direct') {
            foreach ($memberIds as $id) {
                if ($id !== $senderId) {
                    $recipients[$id] = 'direct_message';
                }
            }

            return $recipients;
        }

        if ($parent && (string) $parent->user_id !== $senderId) {
            $recipients[(string) $parent->user_id] = 'reply';
        }

        // A mention wins over a reply for the same person: one notification each.
        foreach (array_unique(array_map('strval', (array) $message->mentions)) as $id) {
            if ($id !== $senderId) {
                $recipients[$id] = 'mention';
            }
        }

        // Only people who are really members of this channel.
        return array_intersect_key($recipients, array_flip($memberIds));
    }

    /**
     * One unread notification per conversation: update it instead of piling up new ones.
     *
     * @param  array<string, mixed>  $data
     */
    private function upsertDirect(string $userId, string $channelId, array $data): void
    {
        $existing = Notification::where('user_id', $userId)
            ->where('type', 'direct_message')
            ->where('data.channel_id', $channelId)
            ->whereNull('read_at')
            ->first();

        if ($existing) {
            $existing->data = array_merge($data, ['count' => (int) data_get($existing->data, 'count', 1) + 1]);
            $existing->created_at = now(); // moves it to the top of the feed
            $existing->save();

            return;
        }

        Notification::create([
            'user_id' => $userId,
            'type' => 'direct_message',
            'data' => array_merge($data, ['count' => 1]),
            'read_at' => null,
        ]);
    }
}