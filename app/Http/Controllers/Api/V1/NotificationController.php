<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class NotificationController extends Controller
{
    // Activities feed
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'unread' => ['nullable', 'boolean'],
            'type' => ['nullable', 'in:mention,reply,invite,reminder,direct_message'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $userId = (string) $request->user()->getKey();

        $notifications = Notification::where('user_id', $userId)
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->orderBy('created_at', 'desc')
            ->paginate((int) $request->input('per_page', 20));

        return Response::success('Notifications retrieved successfully.', [
            'notifications' => $notifications->items(),
            'unread_count' => $this->unreadCount($userId),
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
                'last_page' => $notifications->lastPage(),
                'has_more_pages' => $notifications->hasMorePages(),
            ],
        ]);
    }

    // Number for the bell badge
    public function unread(Request $request): JsonResponse
    {
        return Response::success('Unread count retrieved successfully.', [
            'unread_count' => $this->unreadCount((string) $request->user()->getKey()),
        ]);
    }

    // Mark one notification as read (only your own)
    public function markAsRead(Request $request, string $id): JsonResponse
    {
        $notification = Notification::where('_id', $id)
            ->where('user_id', (string) $request->user()->getKey())
            ->first();

        if (! $notification) {
            return Response::error('Notification not found.', 404);
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return Response::success('Notification marked as read.', ['notification' => $notification]);
    }

    // Mark all of your notifications as read
    public function markAllAsRead(Request $request): JsonResponse
    {
        $count = Notification::where('user_id', (string) $request->user()->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return Response::success('All notifications marked as read.', ['updated' => $count]);
    }

    private function unreadCount(string $userId): int
    {
        return Notification::where('user_id', $userId)->whereNull('read_at')->count();
    }
}