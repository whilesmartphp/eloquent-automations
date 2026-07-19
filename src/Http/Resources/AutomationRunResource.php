<?php

namespace Whilesmart\Automations\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AutomationRunResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'automation_id' => $this->automation_id,
            'owner_type' => $this->owner_type,
            'owner_id' => $this->owner_id,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'trigger' => $this->trigger,
            'payload' => $this->payload ?? [],
            'state' => $this->state ?? [],
            'status' => $this->status?->value,
            'automation_version' => $this->automation_version,
            'current_step_key' => $this->current_step_key,
            'waiting_on' => $this->waiting_on,
            'resume_at' => $this->resume_at?->toIso8601String(),
            'error' => $this->error,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
