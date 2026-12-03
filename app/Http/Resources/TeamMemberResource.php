<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class TeamMemberResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => (string) $this->id,
            'team_id' => (string) $this->team_id,
            'role' => $this->role,
            'added_by' => $this->added_by ,
            'joined_by' => $this->joined_by ,
            'joined_date' => $this->joined_date?->toISOString(),
            'left_at' => $this->left_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
