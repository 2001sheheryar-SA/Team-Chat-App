<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the controller checks Gate::authorize('update', $target)
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            // Optional. When sent, it must be a valid mode.
            'mode' => ['sometimes', 'required', Rule::in(User::STATUS_MODES)],

            // Optional. Omit to leave it unchanged. Send null to clear it.
            'custom_status' => ['sometimes', 'nullable', 'array'],
            'custom_status.emoji' => ['nullable', 'string', 'max:16'],
            'custom_status.text' => ['nullable', 'string', 'max:'.config('profile.status.text_max', 100)],
            'custom_status.expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            // At least one of the two must be sent.
            if (! $this->has('mode') && ! $this->has('custom_status')) {
                $validator->errors()->add('mode', 'Send a mode, a custom status, or both.');
                return;
            }

            $custom = $this->input('custom_status');

            if (is_array($custom) && blank($custom['emoji'] ?? null) && blank($custom['text'] ?? null)) {
                $validator->errors()->add('custom_status', 'A custom status needs an emoji or text.');
            }
        }];
    }
}