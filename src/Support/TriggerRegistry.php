<?php

namespace Whilesmart\Automations\Support;

/**
 * The catalogue of trigger sources a host exposes to rule authors. The engine
 * ships none: the host registers what its own packages emit, either through
 * config('automations.triggers') or register() at runtime. Used to describe
 * available triggers to a dashboard and to validate a rule's trigger when the
 * host opts in.
 */
class TriggerRegistry
{
    /**
     * @var array<string, array{key: string, label: string, description: ?string}>
     */
    private array $triggers = [];

    public function register(string $key, string $label, ?string $description = null): void
    {
        $this->triggers[$key] = [
            'key' => $key,
            'label' => $label,
            'description' => $description,
        ];
    }

    public function has(string $key): bool
    {
        return isset($this->triggers[$key]);
    }

    /**
     * @return array<int, array{key: string, label: string, description: ?string}>
     */
    public function all(): array
    {
        return array_values($this->triggers);
    }
}
