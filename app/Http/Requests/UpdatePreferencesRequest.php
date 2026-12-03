<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            // Message Input Send boolean (default false)
            'msg_input_send'          => ['sometimes', 'boolean'],
            'click_reminder'          => ['sometimes', Rule::in(config('profile.preferences.click_reminder', ['selection', 'reminder']))],
            'left_click'              => ['sometimes', Rule::in(config('profile.preferences.left_click', ['default_click', 'open_menu']))],
            'open_company_in_new_tab' => ['sometimes', 'boolean'],
        ];
    }
}

