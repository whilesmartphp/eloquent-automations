<?php

use Whilesmart\Automations\Models\Automation;
use Whilesmart\Automations\Models\AutomationRun;
use Whilesmart\Automations\Models\AutomationStep;

return [
    'register_routes' => env('AUTOMATIONS_REGISTER_ROUTES', true),
    'route_prefix' => env('AUTOMATIONS_ROUTE_PREFIX', 'api'),
    'route_middleware' => ['api', 'auth:sanctum'],

    'tables' => [
        'automations' => env('AUTOMATIONS_TABLE', 'automations'),
        'steps' => env('AUTOMATIONS_STEPS_TABLE', 'automation_steps'),
        'runs' => env('AUTOMATIONS_RUNS_TABLE', 'automation_runs'),
    ],

    'models' => [
        'automation' => Automation::class,
        'step' => AutomationStep::class,
        'run' => AutomationRun::class,
    ],

    // Guard against a mis-authored graph (a cycle of instant steps) looping
    // forever inside a single advance. Waits and delays don't count.
    'max_steps_per_advance' => env('AUTOMATIONS_MAX_STEPS_PER_ADVANCE', 100),

    // Default risk and confirmation applied to an action step that does not
    // set its own.
    'defaults' => [
        'risk' => 'medium',
    ],

    // Trigger sources the host exposes to rule authors, keyed by the trigger
    // string a fired event carries. The host registers what its own packages
    // emit; the engine ships none. Value is a label or [label, description].
    'triggers' => [
        // 'payment.succeeded' => ['Payment succeeded', 'A payment reached a completed state'],
        // 'whatsapp.message_received' => ['WhatsApp message received'],
        // 'form.submitted' => ['Form submitted'],
    ],
];
