<?php

namespace Whilesmart\Automations\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AutomationResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'owner_type' => $this->owner_type,
            'owner_id' => $this->owner_id,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'name' => $this->name,
            'description' => $this->description,
            'trigger' => $this->trigger,
            'conditions' => $this->conditions ?? [],
            'status' => $this->status?->value,
            'version' => $this->version,
            'metadata' => $this->metadata,
            'steps' => AutomationStepResource::collection($this->whenLoaded('steps')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
