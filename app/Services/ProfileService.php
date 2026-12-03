<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Arr;

class ProfileService
{
    /** @param array<string, mixed> $data */
    public function update(User $user, array $data): User
    {
        // Support frontend aliases
        if (isset($data['full_name']) && ! isset($data['name'])) {
            $data['name'] = $data['full_name'];
        }
        if (isset($data['alias']) && ! isset($data['display_name'])) {
            $data['display_name'] = $data['alias'];
        }
        if (isset($data['job_description']) && ! isset($data['job_responsibilities'])) {
            $data['job_responsibilities'] = $data['job_description'];
        }

        $user->fill(Arr::only($data, [
            'name',
            'display_name',
            'title',
            'job_responsibilities',
            'alias',
            // 'two_fa',
        ]));

        // If preferences fields are sent in the same request, save them to preferences
        $prefKeys = ['msg_input_send', 'click_reminder', 'left_click', 'open_company_in_new_tab'];
        $preferencesToUpdate = Arr::only($data, $prefKeys);

        if (! empty($preferencesToUpdate)) {
            $user->preferences = array_merge((array) ($user->preferences ?? []), $preferencesToUpdate);
        }

        $user->save();

        return $user;
    }

    /** @return array<string, mixed> */
    public function settings(User $user): array
    {
        return [
            'show_email' => (bool) $user->show_email,
            'email_visibility' => (bool) $user->show_email,
            'preferences' => $user->preferences,
            'notification_prefs' => $user->notification_prefs,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated settings; only the keys sent are changed
     * @return array<string, mixed>
     */
    public function updateSettings(User $user, array $data): array
    {
        if (array_key_exists('show_email', $data)) {
            $user->show_email = (bool) $data['show_email'];
        }

        if (isset($data['preferences'])) {
            $user->preferences = array_merge((array) $user->preferences, $data['preferences']);
        }

        if (isset($data['notification_prefs'])) {
            $user->notification_prefs = array_merge((array) $user->notification_prefs, $data['notification_prefs']);
        }

        $user->save();

        return $this->settings($user);
    }

    /**
     * Update Email Visibility directly.
     *
     * @return array<string, bool>
     */
    public function updateEmailVisibility(User $user, bool $emailVisible): array
    {
        $user->show_email = (bool) $emailVisible;
        $user->save();

        return [
            'email' => (bool) $user->show_email,
            'show_email' => (bool) $user->show_email,
            'email_visibility' => (bool) $user->show_email,
        ];
    }

    /**
     * Update only User Preferences directly.
     *
     * @param  array<string, mixed>  $preferences
     * @return array<string, mixed>
     */
    public function updatePreferences(User $user, array $preferences): array
    {
        $current = (array) ($user->preferences ?? []);
        $user->preferences = array_merge($current, $preferences);
        $user->save();

        return (array) $user->preferences;
    }
}

