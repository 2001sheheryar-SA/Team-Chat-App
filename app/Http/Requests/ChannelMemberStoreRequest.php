<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ChannelMemberStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => [
                'nullable',
                'string',
                'min:1',
                'required_without:user_ids',
            ],
            'user_ids' => [
                'nullable',
                'array',
                'min:1',
                'required_without:user_id',
            ],
            'user_ids.*' => ['required', 'string', 'min:1', 'distinct'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('user_id') && $this->filled('user_ids')) {
                $validator->errors()->add('user_ids', 'Provide either user_id or user_ids, not both.');
            }
        });
    }
}
