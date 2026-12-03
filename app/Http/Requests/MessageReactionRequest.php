<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MessageReactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['emoji' => ['required', 'string', 'max:32']];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['emoji' => trim((string) $this->input('emoji'))]);
    }
}
