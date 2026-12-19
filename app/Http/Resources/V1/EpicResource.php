<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EpicResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'repository_url' => $this->repository_url,
            'status' => $this->status,
            'assigned_to' => $this->assigned_to,
            'assigned_ai' => $this->assigned_ai,
            'attachments_count' => $this->whenCounted('attachments'),
            'team_ids' => $this->teams()->pluck('teams.id'),
            'tdd' => $this->tdd,
            'ai_mode' => $this->ai_mode,
            'environment' => $this->environment,
            'new_features_to_top' => $this->new_features_to_top,
            'new_tasks_to_top' => $this->new_tasks_to_top,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
