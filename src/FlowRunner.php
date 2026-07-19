<?php

namespace Whilesmart\Automations;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Whilesmart\AgentActions\ActionExecutor;
use Whilesmart\AgentActions\Enums\ActionStatus;
use Whilesmart\AgentActions\Models\AgentAction;
use Whilesmart\Automations\Enums\RunStatus;
use Whilesmart\Automations\Enums\StepType;
use Whilesmart\Automations\Events\AutomationRunCompleted;
use Whilesmart\Automations\Events\AutomationRunFailed;
use Whilesmart\Automations\Models\Automation;
use Whilesmart\Automations\Models\AutomationRun;
use Whilesmart\Automations\Support\ConditionMatcher;
use Whilesmart\Automations\Support\FlowStep;

/**
 * Drives a run through a step graph. It advances instant steps (action, branch)
 * in a loop and parks the run at a wait, a delay, or an async action, to be
 * resumed later by an external event, the timer sweep, or a settled action.
 *
 * A run walks the graph it froze at start, not the live automation, so editing
 * a rule never disturbs a run already in flight. Each action step is recorded
 * and executed as an agent action, keeping individual side effects in their own
 * ledger while this class owns orchestration.
 */
class FlowRunner
{
    public function __construct(
        private ConditionMatcher $matcher,
        private ActionExecutor $executor,
    ) {}

    /**
     * Open a run for an automation, freezing its step graph, and drive it as far
     * as it will go.
     *
     * @param  array<string, mixed>  $payload
     */
    public function start(Automation $automation, Model $owner, array $payload = [], ?Model $subject = null): AutomationRun
    {
        $runModel = config('automations.models.run', AutomationRun::class);
        $definition = $this->snapshot($automation);

        /** @var AutomationRun $run */
        $run = $runModel::create([
            'automation_id' => $automation->getKey(),
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'trigger' => $automation->trigger,
            'payload' => $payload,
            'state' => [],
            'definition' => $definition,
            'status' => RunStatus::Running->value,
            'automation_version' => $automation->version,
            'current_step_key' => data_get($definition, '0.key'),
            'started_at' => now(),
        ]);

        return $this->advance($run);
    }

    /**
     * Continue a waiting run when the event it awaited arrives, folding the new
     * data into the run's state so later steps can read it.
     *
     * @param  array<string, mixed>  $payload
     */
    public function resume(AutomationRun $run, array $payload = []): AutomationRun
    {
        if (! $run->isWaiting()) {
            return $run;
        }

        $run->state = array_merge($run->state ?? [], $payload);

        return $this->moveTo($run, data_get($run->waiting_on, 'next'));
    }

    /**
     * Continue a waiting run because its timer elapsed: a delay resumes to its
     * next step, a timed-out wait to its timeout branch (falling back to next).
     */
    public function resumeDue(AutomationRun $run): AutomationRun
    {
        if (! $run->isWaiting()) {
            return $run;
        }

        $waiting = $run->waiting_on ?? [];
        $next = ($waiting['type'] ?? null) === 'event'
            ? ($waiting['timeout_next'] ?? $waiting['next'] ?? null)
            : ($waiting['next'] ?? null);

        return $this->moveTo($run, $next);
    }

    /**
     * Continue a run parked on an async action once that action has settled.
     * Ignored unless the run is waiting on exactly this action, so it is safe to
     * call from a global action-settled listener.
     */
    public function resumeFromAction(AutomationRun $run, AgentAction $action, bool $failed): AutomationRun
    {
        $waiting = $run->waiting_on ?? [];

        if (! $run->isWaiting() || ($waiting['type'] ?? null) !== 'action') {
            return $run;
        }

        if ((int) ($waiting['action_id'] ?? 0) !== (int) $action->getKey()) {
            return $run;
        }

        $this->recordAction($run, (string) $waiting['step_key'], $action);

        if ($failed) {
            return $this->fail($run, "Step {$waiting['step_key']} failed: {$action->error}");
        }

        return $this->moveTo($run, $waiting['next'] ?? null);
    }

    private function moveTo(AutomationRun $run, ?string $nextKey): AutomationRun
    {
        $run->forceFill([
            'current_step_key' => $nextKey,
            'waiting_on' => null,
            'resume_at' => null,
            'status' => RunStatus::Running->value,
        ])->save();

        return $this->advance($run);
    }

    public function advance(AutomationRun $run): AutomationRun
    {
        $run->forceFill(['status' => RunStatus::Running->value])->save();

        $budget = (int) config('automations.max_steps_per_advance', 100);

        for ($guard = 0; $guard <= $budget; $guard++) {
            $key = $run->current_step_key;

            if ($key === null) {
                return $this->complete($run);
            }

            $step = $run->stepByKey($key);

            if ($step === null) {
                return $this->fail($run, "Unknown step: {$key}");
            }

            $parked = $this->runStep($step, $run);

            if ($parked !== null) {
                return $parked;
            }
        }

        return $this->fail($run, 'Step budget exceeded; the graph may contain a loop of instant steps.');
    }

    /**
     * Execute one step. Returns the run when it parks or finishes (caller stops
     * the loop), or null to keep advancing.
     */
    private function runStep(FlowStep $step, AutomationRun $run): ?AutomationRun
    {
        return match ($step->type()) {
            StepType::Action => $this->runAction($step, $run),
            StepType::Branch => $this->runBranch($step, $run),
            StepType::Wait => $this->park($run, array_filter([
                'type' => 'event',
                'on' => $step->config('on'),
                'next' => $step->nextKey(),
                'timeout_next' => $step->config('timeout_next_key'),
            ], fn ($v) => $v !== null), $this->timeoutAt($step->config('timeout_seconds'))),
            StepType::Delay => $this->park($run, [
                'type' => 'delay',
                'next' => $step->nextKey(),
            ], now()->addSeconds((int) $step->config('seconds', 0))),
        };
    }

    private function runAction(FlowStep $step, AutomationRun $run): ?AutomationRun
    {
        $async = (bool) $step->config('async', false);
        $action = $this->createAction($step, $run, $async);

        if ($async) {
            return $this->park($run, [
                'type' => 'action',
                'action_id' => $action->getKey(),
                'step_key' => $step->key(),
                'next' => $step->nextKey(),
            ], null);
        }

        $action = $this->executor->execute($action);
        $this->recordAction($run, $step->key(), $action);

        if ($action->status === ActionStatus::Failed) {
            return $this->fail($run, "Step {$step->key()} failed: {$action->error}");
        }

        $run->forceFill(['current_step_key' => $step->nextKey()])->save();

        return null;
    }

    /**
     * A sync action is created confirmed and run immediately. An async action is
     * armed for the agent-actions scheduler (auto-confirm, due now) so that
     * package executes it, and a settled-action listener resumes the run.
     */
    private function createAction(FlowStep $step, AutomationRun $run, bool $async): AgentAction
    {
        $actionModel = config('agent-actions.models.action', AgentAction::class);
        $default = config('automations.defaults.risk', 'medium');

        return $actionModel::create([
            'owner_type' => $run->owner_type,
            'owner_id' => $run->owner_id,
            'action_type' => $step->config('action_type'),
            'payload' => array_merge(
                ['trigger' => $run->payload ?? [], 'state' => $run->state ?? []],
                $step->config('payload', []),
            ),
            'metadata' => [
                'automation_id' => $run->automation_id,
                'automation_run_id' => $run->getKey(),
                'step_key' => $step->key(),
            ],
            'summary' => $step->name(),
            'risk' => $step->config('risk', $default),
            'source_type' => $run->getMorphClass(),
            'source_id' => $run->getKey(),
            'status' => $async ? ActionStatus::Proposed->value : ActionStatus::Confirmed->value,
            'auto_confirm' => $async,
            'next_trigger_at' => $async ? now() : null,
        ]);
    }

    private function recordAction(AutomationRun $run, string $stepKey, AgentAction $action): void
    {
        $state = $run->state ?? [];
        $state['steps'][$stepKey] = [
            'action_id' => $action->getKey(),
            'status' => $action->status?->value,
        ];
        $run->forceFill(['state' => $state])->save();
    }

    private function runBranch(FlowStep $step, AutomationRun $run): ?AutomationRun
    {
        $context = array_merge($run->payload ?? [], $run->state ?? []);
        $next = $step->config('default_next_key');

        foreach ($step->config('branches', []) as $branch) {
            if ($this->matcher->matches($branch['conditions'] ?? [], $context)) {
                $next = $branch['next_key'] ?? null;
                break;
            }
        }

        $run->forceFill(['current_step_key' => $next])->save();

        return null;
    }

    /**
     * @param  array<string, mixed>  $waitingOn
     */
    private function park(AutomationRun $run, array $waitingOn, ?DateTimeInterface $resumeAt): AutomationRun
    {
        $run->forceFill([
            'status' => RunStatus::Waiting->value,
            'waiting_on' => $waitingOn,
            'resume_at' => $resumeAt,
        ])->save();

        return $run;
    }

    private function timeoutAt(mixed $seconds): ?DateTimeInterface
    {
        return $seconds === null ? null : now()->addSeconds((int) $seconds);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function snapshot(Automation $automation): array
    {
        return $automation->steps->map(fn ($step) => [
            'key' => $step->key,
            'name' => $step->name,
            'type' => $step->type->value,
            'config' => $step->config ?? [],
            'next_key' => $step->next_key,
            'position' => $step->position,
        ])->values()->all();
    }

    private function complete(AutomationRun $run): AutomationRun
    {
        $run->forceFill([
            'status' => RunStatus::Completed->value,
            'waiting_on' => null,
            'resume_at' => null,
            'completed_at' => now(),
        ])->save();

        event(new AutomationRunCompleted($run));

        return $run;
    }

    private function fail(AutomationRun $run, string $error): AutomationRun
    {
        $run->forceFill([
            'status' => RunStatus::Failed->value,
            'error' => $error,
        ])->save();

        event(new AutomationRunFailed($run, $error));

        return $run;
    }
}
