<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ChannelMemberResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => (string) $this->joined_by,
            'name' => $this->joinedBy?->name,
            'channel_member_id' => (string) $this->id,
            'added_by' => $this->added_by ? (string) $this->added_by : null,
            'joined_date' => $this->joined_date?->toISOString(),
        ];
    }
}
