<?php

namespace Whilesmart\Automations\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AutomationStepResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'type' => $this->type?->value,
            'config' => $this->config ?? [],
            'next_key' => $this->next_key,
            'position' => $this->position,
        ];
    }
}
