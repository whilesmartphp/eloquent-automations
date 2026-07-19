<?php

namespace Whilesmart\Automations\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Whilesmart\Automations\Enums\AutomationStatus;
use Whilesmart\Automations\Models\Automation;

class AutomationFactory extends Factory
{
    protected $model = Automation::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->sentence(3),
            'trigger' => 'payment.succeeded',
            'conditions' => [],
            'status' => AutomationStatus::Active->value,
            'version' => 1,
            'metadata' => [],
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => AutomationStatus::Draft->value]);
    }

    public function paused(): static
    {
        return $this->state(fn () => ['status' => AutomationStatus::Paused->value]);
    }

    /**
     * Attach a single action step so the automation is runnable by default.
     */
    public function withNoopStep(): static
    {
        return $this->afterCreating(function (Automation $automation) {
            $automation->steps()->create([
                'key' => 'step_0',
                'type' => 'action',
                'config' => ['action_type' => 'noop', 'payload' => []],
                'next_key' => null,
                'position' => 0,
            ]);
        });
    }
}
