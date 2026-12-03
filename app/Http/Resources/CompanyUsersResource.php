<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class CompanyUsersResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => (string) $this->id,
            'name' => (string) $this->name,
            'creator_id' => $this->creator_id ? (string) $this->creator_id : null,
            'members' => $this->whenLoaded('users', fn () =>
            $this->users->map(fn ($u) => [
                'id'   => (string) $u->id,
                'name' => $u->name,
            ])->values()
        ),

        ];
    }
}
