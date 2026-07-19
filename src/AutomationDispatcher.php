<?php

namespace Whilesmart\Automations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Whilesmart\Automations\Enums\RunStatus;
use Whilesmart\Automations\Events\AutomationTriggered;
use Whilesmart\Automations\Models\Automation;
use Whilesmart\Automations\Models\AutomationRun;
use Whilesmart\Automations\Support\ConditionMatcher;

/**
 * The engine's entry point. The host bridges a domain event (a completed
 * payment, an inbound WhatsApp message, a form submission) to a trigger key
 * here. dispatch() starts a run for every active rule whose gate conditions
 * match; resumeWaiting() advances the runs already parked on that event, which
 * is how a conversational flow reads the customer's next reply.
 */
class AutomationDispatcher
{
    public function __construct(
        private ConditionMatcher $matcher,
        private FlowRunner $runner,
    ) {}

    /**
     * Start a run for each active rule on the trigger whose gate conditions
     * match the payload.
     *
     * @param  array<string, mixed>  $payload
     * @return Collection<int, AutomationRun>
     */
    public function dispatch(string $trigger, Model $owner, array $payload = [], ?Model $subject = null): Collection
    {
        $model = config('automations.models.automation', Automation::class);

        $automations = $model::query()
            ->with('steps')
            ->forOwnerKey($owner->getMorphClass(), $owner->getKey())
            ->forTrigger($trigger)
            ->forSubject($subject?->getMorphClass(), $subject?->getKey())
            ->active()
            ->orderBy('id')
            ->get();

        return $automations
            ->filter(fn (Automation $automation) => $this->matcher->matches($automation->conditions ?? [], $payload))
            ->map(function (Automation $automation) use ($owner, $payload, $subject): AutomationRun {
                $run = $this->runner->start($automation, $owner, $payload, $subject);

                event(new AutomationTriggered($automation, $run));

                return $run;
            })
            ->values();
    }

    /**
     * Advance every run parked waiting on this event key for the owner (and
     * subject, when given). Used when the awaited reply or signal arrives.
     *
     * @param  array<string, mixed>  $payload
     * @return Collection<int, AutomationRun>
     */
    public function resumeWaiting(string $event, Model $owner, array $payload = [], ?Model $subject = null): Collection
    {
        $runModel = config('automations.models.run', AutomationRun::class);

        $query = $runModel::query()
            ->forOwnerKey($owner->getMorphClass(), $owner->getKey())
            ->where('status', RunStatus::Waiting->value)
            ->where('waiting_on->on', $event);

        if ($subject !== null) {
            $query->where('subject_type', $subject->getMorphClass())
                ->where('subject_id', $subject->getKey());
        }

        return $query->orderBy('id')->get()
            ->map(fn (AutomationRun $run) => $this->runner->resume($run, $payload))
            ->values();
    }
}
