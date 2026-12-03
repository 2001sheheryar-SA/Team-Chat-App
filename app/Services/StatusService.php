<?php

namespace App\Services;

use App\Events\UserStatusChanged;
use App\Models\User;
use App\Support\Presence\ConnectionTracker;
use Illuminate\Support\Carbon;

class StatusService
{
    public function __construct(private ConnectionTracker $connections) {}

    /**
     * Save what the user chose in the status menu.
     * Either mode or custom status can be updated independently.
     *
     * @param  string|null  $mode            null leaves the mode unchanged
     * @param  bool         $customProvided  false leaves the custom status unchanged
     * @param  array<string, mixed>|null  $custom  null clears it
     */
    public function update(User $user, ?string $mode, bool $customProvided, ?array $custom): User
    {
        if ($mode !== null) {
            $user->status_mode = $mode;
        }

        if ($customProvided) {
            $user->custom_status = $this->normalizeCustom($custom);
        }

        $user->status_changed_at = now();
        $user->save();

        $this->broadcast($user);

        return $user;
    }

    public function clearCustom(User $user): User
    {
        $user->custom_status = null;
        $user->status_changed_at = now();
        $user->save();

        $this->broadcast($user);

        return $user;
    }

    /**
     * The custom status as it should be shown. An expired one counts as cleared,
     * so correctness never depends on a cleanup job.
     *
     * @return array<string, mixed>|null
     */
    public function visibleCustomStatus(User $user): ?array
    {
        $custom = $user->custom_status;

        if (! is_array($custom) || $custom === []) {
            return null;
        }

        $expiresAt = $custom['expires_at'] ?? null;

        if ($expiresAt !== null && Carbon::parse($expiresAt)->isPast()) {
            return null;
        }

        return $custom;
    }

    /**
     * Effective presence, computed in one place:
     * 1. no live connection -> offline
     * 2. the user chose offline -> offline to others (appear offline), but the owner still sees their own mode
     * 3. otherwise the chosen mode
     */
    public function presence(User $user, ?User $viewer = null): string
    {
        $mode = $user->status_mode ?: 'online';

        if ($viewer !== null && (string) $viewer->getKey() === (string) $user->getKey()) {
            return $mode;
        }

        if (! $this->connections->isConnected($user)) {
            return 'offline';
        }

        return $mode === 'offline' ? 'offline' : $mode;
    }

    /**
     * @param  array<string, mixed>|null  $custom
     * @return array<string, mixed>|null
     */
    private function normalizeCustom(?array $custom): ?array
    {
        if ($custom === null) {
            return null;
        }

        $emoji = $custom['emoji'] ?? null;
        $text = $custom['text'] ?? null;

        if (blank($emoji) && blank($text)) {
            return null;
        }

        $expiresAt = $custom['expires_at'] ?? null;

        return [
            'emoji' => $emoji,
            'text' => $text,
            'expires_at' => $expiresAt ? Carbon::parse($expiresAt)->utc()->toIso8601String() : null,
        ];
    }

    private function broadcast(User $user): void
    {
        // Reverb and the broadcasting config come from Waleed. Until they exist, do nothing.
        if (! config('broadcasting.default')) {
            return;
        }

        $companyIds = array_map('strval', (array) ($user->company_ids ?? []));

        if ($companyIds === []) {
            return;
        }

        event(new UserStatusChanged(
            (string) $user->getKey(),
            $companyIds,
            $this->presence($user),
            $this->visibleCustomStatus($user),
        ));
    }
}

