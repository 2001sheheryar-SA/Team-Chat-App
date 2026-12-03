<?php

namespace App\Http\Requests;

use App\Models\Channel;
use App\Services\ChannelAccess;
use App\Services\VoiceInspector;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * POST /voice-notes  (multipart/form-data)
 *   channel_id  required
 *   file        required, the recording
 *   duration    required, whole seconds
 *   waveform[]  optional, peaks 0..100
 */
class StoreVoiceNoteRequest extends FormRequest
{
    private ?Channel $channel = null;

    /**
     * Only members of the channel may upload to it. This runs before validation,
     * so an outsider never gets as far as having a file inspected.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $channelId = $this->input('channel_id');

        if ($user === null || ! is_string($channelId) || trim($channelId) === '') {
            return false;
        }

        $this->channel = app(ChannelAccess::class)
            ->channelFor((string) $user->getAuthIdentifier(), trim($channelId));

        return $this->channel !== null;
    }

    /**
     * The channel found during authorize(), so the controller does not look it up again.
     */
    public function channel(): Channel
    {
        return $this->channel ?? throw new AuthorizationException('You do not have access to this channel.');
    }

    public function recording(): UploadedFile
    {
        $file = $this->file('file');

        if (! $file instanceof UploadedFile) {
            throw new AuthorizationException('No recording was received.');
        }

        return $file;
    }

    /**
     * @return array<int, int>|null
     */
    public function waveform(): ?array
    {
        $waveform = $this->input('waveform');

        return is_array($waveform) ? array_values($waveform) : null;
    }

    protected function failedAuthorization(): never
    {
        throw new AuthorizationException('You do not have access to this channel.');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'channel_id' => ['required', 'string', 'max:64'],
            // Hard ceiling only. The exact limit and the real type are enforced by VoiceInspector.
            'file' => ['required', 'file', 'max:'.config('voice.max_size_kb')],
            'duration' => [
                'required', 'integer',
                'min:'.config('voice.min_duration_seconds'),
                'max:'.config('voice.max_duration_seconds'),
            ],
            'waveform' => ['nullable', 'array', 'max:'.config('voice.waveform_max_points')],
            'waveform.*' => ['numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'No recording was received. Record again, or it is larger than the server allows.',
            'file.file' => 'The recording failed to upload. It may be larger than the server allows.',
            'file.max' => 'The recording is too large.',
            'duration.required' => 'The length of the voice note (in seconds) is required.',
            'duration.integer' => 'The length of the voice note must be a whole number of seconds.',
            'duration.min' => 'The voice note is too short.',
            'duration.max' => 'A voice note can be at most :max seconds long.',
            'waveform.max' => 'The waveform can have at most :max points.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // Look at the file content only when everything else is already valid.
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $result = app(VoiceInspector::class)->inspect($this->recording());

            if (! $result['ok']) {
                $validator->errors()->add('file', (string) $result['error']);
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('channel_id'))) {
            $this->merge(['channel_id' => trim($this->input('channel_id'))]);
        }
    }
}
