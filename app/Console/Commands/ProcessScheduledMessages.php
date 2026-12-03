<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\ScheduledMessage;
use App\Models\Reminder;
use App\Models\Notification;
use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Throwable;

class ProcessScheduledMessages extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:process-scheduled-messages';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process scheduled messages and reminders';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $due = ScheduledMessage::where('status', 'pending')
            ->where('scheduled_at', '<=', now())
            ->limit(200)
            ->get();

        foreach ($due as $scheduled) {
            // Claim it first, so two runs can never send the same message twice.
            $claimed = ScheduledMessage::where('_id', $scheduled->getKey())
                ->where('status', 'pending')
                ->update(['status' => 'processing']);

            if ($claimed < 1) {
                continue;
            }

            try {
                $user = User::findOrFail($scheduled->user_id);
                $channel = Channel::findOrFail($scheduled->channel_id);

                // The same permission the messages API uses, so a user who left the
                // channel cannot post from the schedule.
                if (! app(\App\Policies\MessagePolicy::class)->canAccess($user, $channel)->allowed()) {
                    throw new \RuntimeException('The user can no longer post in this channel.');
                }

                // Same fields as ChannelMessageController::store()
                $message = Message::create([
                    'channel_id' => (string) $channel->getKey(),
                    'user_id' => (string) $user->getKey(),
                    'parent_id' => null,
                    'body' => $scheduled->body,
                    'attachments' => 'No',
                    'embeds' => [],
                    'mentions' => [],
                ]);

                $scheduled->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'message_id' => (string) $message->getKey(),
                ]);
            } catch (Throwable $e) {
                report($e);
                $scheduled->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 255)]);
            }
        }

        // 2. Process Reminders
            $dueReminders = Reminder::where('is_triggered', false)
            ->where('remind_at', '<=', now())
            ->limit(200)
            ->get();

        foreach ($dueReminders as $reminder) {
            $claimed = Reminder::where('_id', $reminder->getKey())
                ->where('is_triggered', false)
                ->update(['is_triggered' => true]);

            if ($claimed < 1) {
                continue;
            }

            try {
                Notification::create([
                    'user_id' => (string) $reminder->user_id,
                    'type' => 'reminder',
                    'data' => [
                        'message_id' => (string) $reminder->message_id,
                        'channel_id' => $reminder->channel_id,
                        'company_id' => $reminder->company_id,
                        'team_id' => $reminder->team_id,
                    ],
                    'read_at' => null,
                ]);
            } catch (Throwable $e) {
                report($e);
                $reminder->update(['is_triggered' => false]); // try again on the next run
            }
        }
    }
}