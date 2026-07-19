<?php

namespace Whilesmart\Automations\Console;

use Illuminate\Console\Command;
use Whilesmart\Automations\FlowRunner;
use Whilesmart\Automations\Models\AutomationRun;

/**
 * Resumes runs whose delay or wait-timeout has elapsed. The host schedules it,
 * e.g. Schedule::command('automations:process-waiting')->everyMinute().
 */
class ProcessWaitingRunsCommand extends Command
{
    protected $signature = 'automations:process-waiting';

    protected $description = 'Resume automation runs whose delay or wait timeout has elapsed.';

    public function handle(FlowRunner $runner): int
    {
        /** @var class-string<AutomationRun> $model */
        $model = config('automations.models.run', AutomationRun::class);

        $processed = 0;

        $model::query()->dueForResume()->get()->each(function (AutomationRun $run) use ($runner, &$processed) {
            $runner->resumeDue($run);
            $processed++;
        });

        $this->info("Resumed {$processed} run(s).");

        return self::SUCCESS;
    }
}
