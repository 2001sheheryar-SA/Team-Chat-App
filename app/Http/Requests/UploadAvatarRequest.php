<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $min = config('profile.avatar.min_dimension', 64);
        $max = config('profile.avatar.max_dimension', 4096);
        $maxKb = config('profile.avatar.max_kb', 2048);

        return [
            // Accepts exactly one avatar file (only jpg, jpeg, png, max 2MB)
            'avatar' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png',
                'max:'.$maxKb,
                "dimensions:min_width=$min,min_height=$min,max_width=$max,max_height=$max",
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'avatar.required' => 'An avatar image file is required.',
            'avatar.file'     => 'The avatar must be a valid uploaded file.',
            'avatar.mimes'    => 'The avatar must be a file of type: jpg, jpeg, png. Other file types are not accepted.',
            'avatar.max'      => 'The avatar size must not exceed 2 MB (2048 KB).',
        ];
    }
}

