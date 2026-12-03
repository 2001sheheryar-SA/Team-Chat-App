<?php

namespace App\Http\Requests;

use App\Models\Channel;
use Illuminate\Foundation\Http\FormRequest;

class ChannelUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'type' => ['sometimes', 'required', 'string', 'in:'.implode(',', Channel::TEAM_TYPES)],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'message_permission' => ['sometimes', 'required', 'string', 'in:'.implode(',', Channel::MESSAGE_PERMISSIONS)],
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
