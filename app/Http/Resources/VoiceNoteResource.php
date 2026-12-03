<?php

namespace App\Http\Resources;

use App\Models\VoiceNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * @mixin VoiceNote
 */
class VoiceNoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $id = (string) $this->resource->getKey();
        $expires = now()->addMinutes((int) config('voice.url_ttl_minutes'));

        // Relative signed links (no host). The frontend adds its API base address in front,
        // so the links stay valid whatever address the API is reached on.
        $url = URL::temporarySignedRoute('voice-notes.file', $expires, ['voiceNote' => $id], false);
        $downloadUrl = URL::temporarySignedRoute('voice-notes.file', $expires, ['voiceNote' => $id, 'download' => 1], false);

        return [
            'id' => $id,
            'channel_id' => $this->channel_id,
            'message_id' => $this->message_id,
            'uploader_id' => $this->uploader_id,
            'duration' => $this->duration,
            'size' => $this->size,
            'mime_type' => $this->mime_type,
            'waveform' => $this->waveform,
            'status' => $this->status,
            'url' => $url,
            'download_url' => $downloadUrl,
            'url_expires_at' => $expires->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
