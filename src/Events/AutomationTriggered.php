<?php

namespace Whilesmart\Automations\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Whilesmart\Automations\Models\Automation;
use Whilesmart\Automations\Models\AutomationRun;

/**
 * Fired when a rule matched a trigger and a run was started for it. The run may
 * already be complete (an instant flow) or parked at a wait.
 */
class AutomationTriggered
{
    use Dispatchable;

    public function __construct(
        public Automation $automation,
        public AutomationRun $run,
    ) {}
}
