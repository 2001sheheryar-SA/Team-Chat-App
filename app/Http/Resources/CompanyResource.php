<?php

namespace App\Http\Resources;

use App\Models\UserRoles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyResource extends JsonResource
{
    
    protected ?UserRoles $membership = null;

    public function withRole(?UserRoles $roles): static
    {
        $this->membership = $roles;
        return $this;
    }
    public function toArray(Request $request): array
    {

        return [
            'id' => $this->id,
            'name' => $this->name,
            'creator_id' => $this->creator_id,
            'roles'       => $this->membership?->roles,
            'user_ids' => $this->user_ids,

        //     'users' => $this->whenLoaded('users', fn () =>
        //     $this->users->map(fn ($u) => [
        //         'id'   => (string) $u->id,
        //         'name' => $u->name,
        //     ])->values()
        // ),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
