<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSettingsRequest extends FormRequest
{
    /** Keys allowed at each level. Anything else is rejected so the schema cannot drift. */
    private const ALLOWED = [
        '' => ['show_email', 'preferences', 'notification_prefs'],
        'preferences' => [
            'msg_input_send',
            'click_reminder',
            'left_click',
            'open_company_in_new_tab',
        ],
        'notification_prefs' => ['muted_channel_ids'],
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'show_email' => ['sometimes', 'boolean'],
            'preferences' => ['sometimes', 'array'],
            'preferences.msg_input_send' => ['sometimes', 'boolean'],
            'preferences.click_reminder' => ['sometimes', Rule::in(config('profile.preferences.click_reminder'))],
            'preferences.left_click' => ['sometimes', Rule::in(config('profile.preferences.left_click'))],
            'preferences.open_company_in_new_tab' => ['sometimes', 'boolean'],
            'notification_prefs' => ['sometimes', 'array'],
            'notification_prefs.muted_channel_ids' => ['sometimes', 'array'],
            'notification_prefs.muted_channel_ids.*' => ['string'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (self::ALLOWED as $scope => $allowed) {
                $data = $scope === '' ? $this->all() : $this->input($scope);

                if (! is_array($data)) {
                    continue;
                }

                foreach (array_keys($data) as $key) {
                    if (! in_array($key, $allowed, true)) {
                        $path = $scope === '' ? $key : "$scope.$key";
                        $validator->errors()->add($path, 'Unknown setting.');
                    }
                }
            }
        }];
    }
}

