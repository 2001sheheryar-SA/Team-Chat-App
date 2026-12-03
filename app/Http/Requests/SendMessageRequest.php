<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:10000', 'required_without_all:attachment,voice_note_id'],
            'mentions' => ['nullable', 'array', 'max:100'],
            'mentions.*' => ['string', 'regex:/^[a-fA-F0-9]{24}$/'],
            'is_important' => ['nullable', 'boolean'],
            //'attachment' => ['nullable', 'array', 'max:5'],
            'voice_note_id' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'attachment' => [
                'file',
                'max:10240',
                'mimetypes:image/jpeg,image/png,image/gif,image/webp,application/pdf,text/plain,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,audio/mpeg,audio/mp4,audio/x-m4a,audio/aac,audio/wav,audio/x-wav,audio/ogg,audio/webm,video/webm',
            ],
            'poll_id' => ['nullable', 'string'],
            'is_code' => ['nullable', 'boolean'],
            

        ];
    }


    public function messages(): array
    {
        return [
            'mentions.*.regex' => 'The mentions field contains user_ids of members.',
            'image.max' => 'The attachment may not be larger than 10 MB.',
            'body.required_without_all' => 'Send a message text, a file or a voice note.',
            
        ];
    }


    protected function prepareForValidation(): void
    {

    if ($this->filled('voice_note_id') && $this->hasFile('attachment')) {
        $this->files->remove('attachment');
    }

        if ($this->has('body')) {
            $this->merge(['body' => trim((string) $this->input('body'))]);
        }
    }
}
