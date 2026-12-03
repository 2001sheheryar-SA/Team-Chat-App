<?php

namespace App\Http\Resources;

use App\Services\StatusService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The owner's view of their own account, including settings and status. */
class MeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return array_merge((new UserResource($user))->toArray($request), [
            'email' => $user->email,
            // The owner sees their own chosen mode, even when they appear offline to others.
            // 'presence' => app(StatusService::class)->presence($user, $user),
            'show_email' => (bool) $user->show_email,
            'email_visibility' => ! (bool) $user->show_email,
            'status_mode' => $user->status_mode,
            'status_changed_at' => $user->status_changed_at?->toIso8601String(),
            'preferences' => $user->preferences,
            'notification_prefs' => $user->notification_prefs,
            'password_changed_at' => $user->password_changed_at?->toIso8601String(),
        ]);
    }
}

