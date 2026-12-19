<?php

namespace App\Http\Resources\V1;

use App\Enums\ActorType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $lastHistory = $this->latestHistory;

        return [
            'id' => $this->id,
            'feature_id' => $this->feature_id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'priority' => $this->priority,
            'assigned_to' => $this->assigned_to,
            'assigned_ai' => $this->assigned_ai,
            'attachments_count' => $this->whenCounted('attachments'),
            'order_index' => $this->order_index,
            'tdd' => $this->tdd,
            'ai_mode' => $this->ai_mode,
            'environment' => $this->environment,
            'resolved_tdd' => $this->resolvedTdd(),
            'resolved_ai_mode' => $this->resolvedAiMode(),
            'resolved_environment' => $this->resolvedEnvironment(),
            'last_change' => $lastHistory ? [
                'actor_type' => $lastHistory->actor_type,
                'label' => $lastHistory->actor_type === ActorType::Ai ? 'AI' : 'User',
            ] : null,
            'last_change_at' => $lastHistory?->created_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
