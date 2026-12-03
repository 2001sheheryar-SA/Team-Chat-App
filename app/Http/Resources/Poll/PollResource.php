<?php

declare(strict_types=1);

namespace App\Http\Resources\Poll;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;


class PollResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => (string) $this->getKey(),
            'company_id'         => $this->company_id,
            'channel_id'         => $this->channel_id,
            'creator_id'         => $this->creator_id,
            'title'              => $this->title,
            'description'        => $this->description,
            //'questions'          => $this->questions,
            'audience_responses' => $this->audience_responses,
            'results_visibility' => $this->results_visibility,
            'status'             => $this->status,
            'start_now'          => (bool) $this->start_now,
            'start_at'           => $this->start_at?->toIso8601String(),
            'close_at'           => $this->close_at?->toIso8601String(),
            'started_at'         => $this->started_at?->toIso8601String(),
            'closed_at'          => $this->closed_at?->toIso8601String(),
            'created_at'         => $this->created_at?->toIso8601String(),
            'updated_at'         => $this->updated_at?->toIso8601String(),
        ];
    }
}
