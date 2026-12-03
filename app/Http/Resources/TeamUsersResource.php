<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class TeamUsersResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => (string) $this->id,
            'company_id' => (string) $this->company_id,
            'creator_id' => $this->creator_id ? (string) $this->creator_id : null,
            'name' => $this->name,
            'description' => $this->description,
            //'user_ids' => $this->user_ids ?? [],

            'members' => $this->whenLoaded('users', fn () =>
            $this->users->map(fn ($u) => [
                'id'   => (string) $u->id,
                'name' => $u->name,
            ])->values()
        ),

            // 'deleted_at' => $this->deleted_at?->toISOString(),
            // 'created_at' => $this->created_at?->toISOString(),
            // 'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
