<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ScheduledMessage;
use Illuminate\Http\Request;
use App\Models\Channel;
use Illuminate\Support\Facades\Gate;
use APP\Models\Message;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ScheduledMessageController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'channel_id' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'body' => ['required', 'string', 'max:4000'],
            'scheduled_at' => ['required', 'date'],
            'timezone' => ['nullable', 'timezone'],
        ]);

        // Read the time in the user's own timezone, store it in UTC.
        $at = Carbon::parse($data['scheduled_at'], $data['timezone'] ?? config('app.timezone'))->utc();

        if ($at->lte(now())) {
            throw ValidationException::withMessages(['scheduled_at' => ['The scheduled time must be in the future.']]);
        }
        if ($at->gt(now()->addYear())) {
            throw ValidationException::withMessages(['scheduled_at' => ['The scheduled time must be within one year.']]);
        }

        $channel = Channel::findOrFail($data['channel_id']);

        $access = app(\App\Policies\MessagePolicy::class)->canAccess($request->user(), $channel);

        if ($access->denied()) {
            return response()->json([
                'success' => false,
                'message' => $access->message() ?: 'You cannot post in this channel.',
                'data' => null,
            ], 403);
        }

        $scheduled = ScheduledMessage::create([
            'user_id' => (string) $request->user()->getKey(),
            'channel_id' => (string) $channel->getKey(),
            'body' => $data['body'],
            'scheduled_at' => $at,
            'status' => 'pending',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Message scheduled successfully',
            'data' => $scheduled,
        ], 201);
    }

    public function index(Request $request)
    {
        $userId = (string) $request->user()->getKey();

        $messages = ScheduledMessage::where('user_id', $userId)
            ->where('status', 'pending')
            ->get();

        return response()->json(['data' => $messages]);
    }
}