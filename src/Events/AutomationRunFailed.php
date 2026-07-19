<?php

namespace Whilesmart\Automations\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Whilesmart\Automations\Models\AutomationRun;

class AutomationRunFailed
{
    use Dispatchable;

    public function __construct(
        public AutomationRun $run,
        public ?string $error = null,
    ) {}
}
