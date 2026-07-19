<?php

namespace Whilesmart\Automations\Listeners;

use Whilesmart\AgentActions\Events\AgentActionExecuted;
use Whilesmart\AgentActions\Events\AgentActionFailed;
use Whilesmart\Automations\FlowRunner;
use Whilesmart\Automations\Models\AutomationRun;

/**
 * Bridges a settled agent action back into the flow: when an async action step's
 * agent action executes or fails, the run parked on it continues. Actions raised
 * outside a run carry no run id and are ignored.
 */
class ResumeRunOnActionSettled
{
    public function __construct(private FlowRunner $runner) {}

    public function handle(AgentActionExecuted|AgentActionFailed $event): void
    {
        $action = $event->action;
        $runId = $action->metadata['automation_run_id'] ?? null;

        if ($runId === null) {
            return;
        }

        $runModel = config('automations.models.run', AutomationRun::class);
        $run = $runModel::find($runId);

        if ($run === null) {
            return;
        }

        $this->runner->resumeFromAction($run, $action, $event instanceof AgentActionFailed);
    }
}
