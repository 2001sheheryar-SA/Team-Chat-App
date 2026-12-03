<?php

namespace App\Http\Requests;

use App\Models\Channel;
use Illuminate\Foundation\Http\FormRequest;

class ChannelStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'type' => ['required', 'string', 'in:'.implode(',', Channel::TEAM_TYPES)],
            'description' => ['nullable', 'string', 'max:1000'],
            'message_permission' => ['sometimes', 'string', 'in:'.implode(',', Channel::MESSAGE_PERMISSIONS)],
            'allowed_sender_ids' => ['sometimes', 'array', 'max:100'],
            'allowed_sender_ids.*' => ['string', 'distinct'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if ($this->has('name')) {
            $data['name'] = preg_replace('/\s+/', ' ', trim((string) $this->input('name')));
        }

        if ($this->has('description') && $this->input('description') !== null) {
            $data['description'] = preg_replace('/\s+/', ' ', trim((string) $this->input('description')));
        }

        if ($data !== []) {
            $this->merge($data);
        }
    }
}
