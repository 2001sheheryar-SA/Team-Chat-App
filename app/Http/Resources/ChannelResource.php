<?php

namespace App\Http\Resources;

use App\Models\Channel;
use App\Services\StatusService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChannelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $description = $this->description;
        $otherUser = null;
        $currentMember = null;

        if ($this->type === 'direct') {
            $userId = (string) $request->user()?->getKey();
            $members = $this->members()
                ->whereNull('deleted_at')
                ->with('joinedBy')
                ->get();
            $currentMember = $members->first(
                fn ($member): bool => (string) $member->joined_by === $userId
            );
            $otherMember = $members->first(
                fn ($member): bool => (string) $member->joined_by !== $userId
            );
            $otherUser = $otherMember?->joinedBy;
            $description = $otherUser?->name;
        }

        $resource = [
            'id' => (string) $this->id,
            'company_id' => $this->company_id ? (string) $this->company_id : null,
            'team_id' => $this->team_id === null ? null : (string) $this->team_id,
            'creator_id' => $this->creator_id ? (string) $this->creator_id : null,
            'name' => $this->name,
            'type' => $this->type,
            'description' => $description,
            'message_permission' => $this->message_permission ?? Channel::DEFAULT_MESSAGE_PERMISSION,
            'allowed_sender_ids' => array_values(array_map(
                'strval',
                is_array($this->allowed_sender_ids ?? null) ? $this->allowed_sender_ids : []
            )),
            'deleted_at' => $this->deleted_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];

        if ($this->type === 'direct') {
            $resource['is_recent'] = $currentMember?->is_recent ?? true;
            $resource['last_message_at'] = $this->last_message_at?->toISOString();
        }

        if ($otherUser) {
            $statuses = app(StatusService::class);
            $resource['other_user'] = [
                'id' => (string) $otherUser->getKey(),
                'name' => $otherUser->name,
                'presence' => $statuses->presence($otherUser, $request->user()),
                'custom_status' => $statuses->visibleCustomStatus($otherUser),
            ];
        }

        return $resource;
    }
}
