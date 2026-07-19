<?php

namespace Whilesmart\Automations\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Whilesmart\Automations\Models\AutomationRun;

class AutomationRunCompleted
{
    use Dispatchable;

    public function __construct(public AutomationRun $run) {}
}
