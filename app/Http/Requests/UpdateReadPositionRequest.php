<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateReadPositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['last_read_message_id' => ['required', 'string', 'regex:/^[a-fA-F0-9]{24}$/']];
    }
}
