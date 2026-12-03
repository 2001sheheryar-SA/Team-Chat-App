<?php

namespace App\Http\Resources;

use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;

class PinnedMessageResource extends JsonResource
{
    public function toArray($request): array
    {
       

        return [
            'id' => (string) $this->_id,
            'channel_id' => (string) $this->channel_id,
            'user_id' => (string) $this->user_id,
            'message' => new MessageResource( Message::find((string) $this->message_id)),
            'created_at' => optional($this->created_at)->format('Y-m-d H:i:s'),
            'updated_at' => optional($this->updated_at)->format('Y-m-d H:i:s'),
        ];
    }
}
