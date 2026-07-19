<?php

namespace Whilesmart\Automations\Support;

use Whilesmart\Automations\Enums\StepType;

/**
 * A single step from a run's frozen definition. Wraps the snapshot array so the
 * runner reads a step the same way whether it came from the live model or the
 * run's captured copy.
 */
class FlowStep
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(private array $data) {}

    public function key(): string
    {
        return $this->data['key'];
    }

    public function name(): ?string
    {
        return $this->data['name'] ?? null;
    }

    public function type(): StepType
    {
        return StepType::from($this->data['type']);
    }

    public function nextKey(): ?string
    {
        return $this->data['next_key'] ?? null;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return data_get($this->data['config'] ?? [], $key, $default);
    }
}
