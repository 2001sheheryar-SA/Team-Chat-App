<?php

declare(strict_types=1);

namespace App\Http\Resources\Poll;

use App\Models\PollModels\Poll;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;


class PollResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => (string) $this->getKey(),
            'poll_id'         => $this->poll_id,
            'type'         => $this->type,
            'question'         => $this->question,
            'total_votes'              => $this->total_votes,
            //'required'        => $this->required,
           
            //'multiple_select' => $this->multiple_select,
            // 'options' => $this->options,
            // 'answers'             => $this->answers,

            $this->type === Poll::TYPE_OPEN_ENDED ? 'answers' : 'options' => $this->type === Poll::TYPE_OPEN_ENDED
                ? $this->answers 
                : $this->options,
            'created_at'         => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at'         => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}
