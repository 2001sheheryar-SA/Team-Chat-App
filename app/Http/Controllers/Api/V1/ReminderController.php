<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Reminder;
use App\Policies\MessagePolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\ValidationException;

class ReminderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $reminders = Reminder::where('user_id', (string) $request->user()->getKey())
            ->where('is_triggered', false)
            ->orderBy('remind_at', 'asc')
            ->get();

        return Response::success('Reminders retrieved successfully.', ['reminders' => $reminders]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message_id' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'remind_at' => ['required', 'date'],
            'timezone' => ['nullable', 'timezone'],
        ]);

        // Read the time in the user's own timezone, store it in UTC.
        $at = Carbon::parse($data['remind_at'], $data['timezone'] ?? config('app.timezone'))->utc();

        if ($at->lte(now())) {
            throw ValidationException::withMessages(['remind_at' => ['The reminder time must be in the future.']]);
        }
        if ($at->gt(now()->addYear())) {
            throw ValidationException::withMessages(['remind_at' => ['The reminder time must be within one year.']]);
        }

        $message = Message::findOrFail($data['message_id']);
        $channel = Channel::findOrFail($message->channel_id);

        $access = app(MessagePolicy::class)->canAccess($request->user(), $channel);

        if ($access->denied()) {
            return Response::error($access->message() ?: 'You cannot access this message.', 403);
        }

        // One pending reminder per user and message: setting it again moves the time.
        $reminder = Reminder::updateOrCreate(
            [
                'user_id' => (string) $request->user()->getKey(),
                'message_id' => (string) $message->getKey(),
                'is_triggered' => false,
            ],
            [
                'remind_at' => $at,
                'channel_id' => (string) $channel->getKey(),
                'company_id' => (string) $channel->company_id,
                'team_id' => $channel->team_id ? (string) $channel->team_id : null,
            ]
        );

        return Response::success('Reminder set successfully.', ['reminder' => $reminder], 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $reminder = Reminder::where('_id', $id)
            ->where('user_id', (string) $request->user()->getKey())
            ->where('is_triggered', false)
            ->first();

        if (! $reminder) {
            return Response::error('Reminder not found.', 404);
        }

        $reminder->delete();

        return Response::success('Reminder cancelled successfully.');
    }
}