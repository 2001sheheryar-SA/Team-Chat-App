<?php

namespace App\Http\Resources;

use App\Http\Resources\Poll\PollResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Models\MessageAttachment;

class MessageResource extends JsonResource
{
    public function toArray($request): array
    {
        $deleted = ! is_null($this->deleted_at);
        $sender = $deleted ? null : User::find((string) $this->user_id);
        $messageId = (string) $this->getKey();
        // $attachments = $deleted ? [] : ($this->attachments ?? []);

        // foreach ($attachments as &$attachment) {
        //     unset($attachment['path']);
        // }
        // unset($attachment);


        $files = $deleted
            ? collect()
            : MessageAttachment::where('message_id', $messageId)->get()->map(fn ($a) => [
                'id'        => (string) $a->getKey(),
                'name'      => $a->name,
                'mime_type' => $a->mime_type,
                'size'      => $a->size,
                'is_image'  => str_starts_with((string) $a->mime_type, 'image/'),
                'url'       => $a->url,
        ])->values();

        return [
            'id' => (string) $this->_id,
            'channel_id' => (string) $this->channel_id,
            'parent_id' => $this->parent_id ? (string) $this->parent_id : null,
            'body' => $deleted ? null : $this->body,
            'sender' => $sender ? [
                'id' => (string) $sender->getKey(),
                'name' => $sender->name,
            'voice_note' => ($note = \App\Models\VoiceNote::where('message_id', (string) $this->getKey())->first())
            ? new \App\Http\Resources\VoiceNoteResource($note)
            : null,    
            ] : null,
            'attachment' => $this->attachments,
            'files' => $files,
           // 'details'=>new AttachmentResource($this->whenLoaded('attachments')),
          
            'embeds' => $deleted ? [] : ($this->embeds ?? []),
            'mentions' => $deleted ? [] : array_map('strval', $this->mentions ?? []),
            'is_important' => $this->is_important,
            'is_forwarded' => (bool) ($this->is_forwarded ?? false),
            'forward_tag' => (bool) ($this->is_forwarded ?? false) ? 'Forwarded message' : null,
            'forwarded_from_message_id' => $this->forwarded_from_message_id
                ? (string) $this->forwarded_from_message_id
                : null,
            'is_deleted' => $deleted,
            'placeholder' => $deleted ? 'This message was deleted.' : null,
            'edited_at' => optional($deleted ? null : $this->edited_at)->format('Y-m-d H:i:s'),
            'created_at' => optional($this->created_at)->format('Y-m-d H:i:s'),
            'updated_at' => optional($this->updated_at)->format('Y-m-d H:i:s'),
            'reactions' => $this->emojireactions,
            'poll' => $this->when(
            ! is_null($this->poll_id),
            fn () => $this->poll ? new PollResource($this->poll) : null
            ),
            'is_code'=>$this->is_code,
        ];
    }
}
