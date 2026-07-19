<?php

namespace Whilesmart\Automations\Support;

/**
 * Turns a definition payload into step rows. An explicit `steps` graph is taken
 * as authored; the `actions` shorthand is expanded into a linear chain of
 * action steps, each pointing at the next, so the common "just run these in
 * order" case needs no graph wiring.
 */
class StepDefinition
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<int, array<string, mixed>>
     */
    public static function fromInput(array $input): array
    {
        if (! empty($input['steps'])) {
            return array_values(array_map(
                fn (array $step, int $i) => [
                    'key' => $step['key'],
                    'name' => $step['name'] ?? null,
                    'type' => $step['type'],
                    'config' => $step['config'] ?? [],
                    'next_key' => $step['next_key'] ?? null,
                    'position' => $step['position'] ?? $i,
                ],
                $input['steps'],
                array_keys($input['steps']),
            ));
        }

        $actions = array_values($input['actions'] ?? []);
        $last = count($actions) - 1;

        return array_map(fn (array $action, int $i) => [
            'key' => "step_{$i}",
            'name' => $action['name'] ?? null,
            'type' => 'action',
            'config' => array_filter([
                'action_type' => $action['action_type'],
                'payload' => $action['payload'] ?? [],
                'risk' => $action['risk'] ?? null,
            ], fn ($v) => $v !== null),
            'next_key' => $i < $last ? 'step_'.($i + 1) : null,
            'position' => $i,
        ], $actions, array_keys($actions));
    }
}
