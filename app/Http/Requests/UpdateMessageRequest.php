<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:10000'],
            'mentions' => ['nullable', 'array', 'max:100'],
            'mentions.*' => ['string', 'regex:/^[a-fA-F0-9]{24}$/'],
        ];
    }


     public function messages(): array
    {
        return [
            'mentions.*.regex' => 'The mentions field contains user_ids of members.',
            
        ];
    }


    

    protected function prepareForValidation(): void
    {
        $this->merge(['body' => trim((string) $this->input('body'))]);
    }
}
