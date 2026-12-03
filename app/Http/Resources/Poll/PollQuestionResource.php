<?php

declare(strict_types=1);

namespace App\Http\Resources\Poll;

use App\Models\PollModels\Poll;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;


class PollQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => (string) $this->getKey(),
            'poll_id'         => $this->poll_id,
            'type'         => $this->type,
            'question'         => $this->question,
            'required'        => $this->required,
            'multiple_select' => $this->multiple_select,
            'choices'  => array_map(function ($option) {
            // Handle whether each option is stored as an array or an object
                    return is_array($option) ? ($option['choice'] ?? $option) : ($option->choice ?? $option);
            }, $this->options ?? []),

            'answers'             => null,
            'created_at'         => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at'         => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}
