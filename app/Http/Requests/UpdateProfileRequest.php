<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'full_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'display_name' => ['sometimes', 'nullable', 'string', 'max:50'],
            'alias' => ['sometimes', 'nullable', 'string', 'max:50'],
            'title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'job_responsibilities' => ['sometimes', 'nullable', 'array', 'max:5'],
            'job_responsibilities.*' => ['string', 'max:255'],
            'job_description' => ['sometimes', 'nullable', 'array', 'max:5'],
            'job_description.*' => ['string', 'max:255'],
            // 'two_fa' => ['sometimes', 'nullable', 'integer'],
            'company_id' => ['sometimes', 'nullable', 'string'],
            // Preferences embedded in profile update
            'msg_input_send' => ['sometimes', 'boolean'],
            'click_reminder' => ['sometimes', 'string'],
            'left_click' => ['sometimes', 'string'],
            'open_company_in_new_tab' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'job_responsibilities.max' => 'You can specify a maximum of 5 job responsibilities.',
            'job_responsibilities.*.string' => 'Each job responsibility must be a valid text string.',
            'job_responsibilities.*.max' => 'Each job responsibility may not exceed 255 characters.',
        ];
    }
}

