<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestOwner;
use Tests\Support\TestSource;
use Tests\TestCase;
use Whilesmart\AgentActions\Models\AgentAction;
use Whilesmart\Automations\AutomationDispatcher;
use Whilesmart\Automations\Events\AutomationRunCompleted;
use Whilesmart\Automations\Events\AutomationTriggered;
use Whilesmart\Automations\Models\Automation;

class AutomationFlowTest extends TestCase
{
    #[Test]
    public function an_instant_single_action_flow_runs_to_completion(): void
    {
        Event::fake([AutomationTriggered::class, AutomationRunCompleted::class]);

        $owner = TestOwner::create();
        $this->automation($owner, [], [
            ['key' => 'step_0', 'type' => 'action', 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $runs = app(AutomationDispatcher::class)->dispatch('payment.succeeded', $owner, ['amount' => 150]);

        $this->assertCount(1, $runs);
        $this->assertSame('completed', $runs->first()->status->value);

        $this->assertDatabaseCount('agent_actions', 1);
        $action = AgentAction::query()->first();
        $this->assertSame('executed', $action->status->value);
        $this->assertSame($runs->first()->getKey(), $action->metadata['automation_run_id']);

        Event::assertDispatched(AutomationTriggered::class);
        Event::assertDispatched(AutomationRunCompleted::class);
    }

    #[Test]
    public function a_two_step_action_chain_executes_both_steps(): void
    {
        $owner = TestOwner::create();
        $this->automation($owner, [], [
            ['key' => 'step_0', 'type' => 'action', 'config' => ['action_type' => 'noop'], 'next_key' => 'step_1'],
            ['key' => 'step_1', 'type' => 'action', 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $runs = app(AutomationDispatcher::class)->dispatch('payment.succeeded', $owner, []);

        $this->assertSame('completed', $runs->first()->status->value);
        $this->assertDatabaseCount('agent_actions', 2);
    }

    #[Test]
    public function a_branch_routes_by_condition(): void
    {
        $owner = TestOwner::create();
        $this->automation($owner, [], [
            ['key' => 'gate', 'type' => 'branch', 'position' => 0, 'config' => [
                'branches' => [
                    ['conditions' => [['field' => 'amount', 'operator' => 'gte', 'value' => 100]], 'next_key' => 'big'],
                ],
                'default_next_key' => 'small',
            ]],
            ['key' => 'big', 'type' => 'action', 'position' => 1, 'config' => ['action_type' => 'noop'], 'next_key' => null],
            ['key' => 'small', 'type' => 'action', 'position' => 2, 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $big = app(AutomationDispatcher::class)->dispatch('payment.succeeded', $owner, ['amount' => 150])->first();
        $this->assertArrayHasKey('big', $big->state['steps']);

        $small = app(AutomationDispatcher::class)->dispatch('payment.succeeded', $owner, ['amount' => 50])->first();
        $this->assertArrayHasKey('small', $small->state['steps']);
    }

    #[Test]
    public function a_wait_parks_the_run_until_the_event_arrives(): void
    {
        $owner = TestOwner::create();
        $this->automation($owner, ['trigger' => 'whatsapp.message_received'], [
            ['key' => 'ask', 'type' => 'action', 'position' => 0, 'config' => ['action_type' => 'noop'], 'next_key' => 'wait_reply'],
            ['key' => 'wait_reply', 'type' => 'wait', 'position' => 1, 'config' => ['on' => 'whatsapp.reply'], 'next_key' => 'thanks'],
            ['key' => 'thanks', 'type' => 'action', 'position' => 2, 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $run = app(AutomationDispatcher::class)->dispatch('whatsapp.message_received', $owner, [])->first();

        $this->assertSame('waiting', $run->status->value);
        $this->assertSame('whatsapp.reply', $run->waiting_on['on']);
        $this->assertDatabaseCount('agent_actions', 1);

        $resumed = app(AutomationDispatcher::class)->resumeWaiting('whatsapp.reply', $owner, ['reply' => 'yes'])->first();

        $this->assertSame('completed', $resumed->status->value);
        $this->assertSame('yes', $resumed->state['reply']);
        $this->assertDatabaseCount('agent_actions', 2);
    }

    #[Test]
    public function a_delay_parks_the_run_until_the_timer_elapses(): void
    {
        $owner = TestOwner::create();
        $this->automation($owner, [], [
            ['key' => 'hold', 'type' => 'delay', 'position' => 0, 'config' => ['seconds' => 3600], 'next_key' => 'done'],
            ['key' => 'done', 'type' => 'action', 'position' => 1, 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $run = app(AutomationDispatcher::class)->dispatch('payment.succeeded', $owner, [])->first();
        $this->assertSame('waiting', $run->status->value);
        $this->assertNotNull($run->resume_at);
        $this->assertDatabaseCount('agent_actions', 0);

        $this->travelTo(now()->addHours(2));
        $this->artisan('automations:process-waiting')->assertSuccessful();

        $this->assertSame('completed', $run->fresh()->status->value);
        $this->assertDatabaseCount('agent_actions', 1);
    }

    #[Test]
    public function a_rule_whose_gate_conditions_fail_starts_no_run(): void
    {
        $owner = TestOwner::create();
        $this->automation($owner, ['conditions' => [['field' => 'amount', 'operator' => 'gte', 'value' => 100]]], [
            ['key' => 'step_0', 'type' => 'action', 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $runs = app(AutomationDispatcher::class)->dispatch('payment.succeeded', $owner, ['amount' => 50]);

        $this->assertCount(0, $runs);
        $this->assertDatabaseCount('automation_runs', 0);
    }

    #[Test]
    public function paused_rules_and_other_triggers_do_not_fire(): void
    {
        $owner = TestOwner::create();
        $this->automation($owner, ['status' => 'paused'], [
            ['key' => 'step_0', 'type' => 'action', 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);
        $this->automation($owner, ['trigger' => 'form.submitted'], [
            ['key' => 'step_0', 'type' => 'action', 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $this->assertCount(0, app(AutomationDispatcher::class)->dispatch('payment.succeeded', $owner, []));
    }

    #[Test]
    public function a_subject_bound_rule_fires_only_for_its_subject(): void
    {
        $owner = TestOwner::create();
        $formA = TestSource::create(['label' => 'form-a']);
        $formB = TestSource::create(['label' => 'form-b']);

        $this->automation($owner, [
            'trigger' => 'form.submitted',
            'subject_type' => $formA->getMorphClass(),
            'subject_id' => $formA->getKey(),
        ], [
            ['key' => 'step_0', 'type' => 'action', 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $this->assertCount(1, app(AutomationDispatcher::class)->dispatch('form.submitted', $owner, [], $formA));
        $this->assertCount(0, app(AutomationDispatcher::class)->dispatch('form.submitted', $owner, [], $formB));
        $this->assertCount(0, app(AutomationDispatcher::class)->dispatch('form.submitted', $owner, []));
    }

    #[Test]
    public function a_run_walks_its_frozen_graph_even_after_the_rule_is_edited(): void
    {
        $owner = TestOwner::create();
        $automation = $this->automation($owner, ['trigger' => 'whatsapp.message_received'], [
            ['key' => 'ask', 'type' => 'action', 'position' => 0, 'config' => ['action_type' => 'noop'], 'next_key' => 'wait'],
            ['key' => 'wait', 'type' => 'wait', 'position' => 1, 'config' => ['on' => 'reply'], 'next_key' => 'after'],
            ['key' => 'after', 'type' => 'action', 'position' => 2, 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $run = app(AutomationDispatcher::class)->dispatch('whatsapp.message_received', $owner, [])->first();
        $this->assertSame('waiting', $run->status->value);

        // Rewrite the live rule out from under the in-flight run.
        $automation->steps()->forceDelete();
        $this->assertDatabaseCount('automation_steps', 0);

        $resumed = app(AutomationDispatcher::class)->resumeWaiting('reply', $owner, [])->first();

        $this->assertSame('completed', $resumed->status->value);
        $this->assertDatabaseCount('agent_actions', 2);
    }

    #[Test]
    public function an_async_action_is_handed_to_the_scheduler_and_resumes_on_settle(): void
    {
        $owner = TestOwner::create();
        $this->automation($owner, [], [
            ['key' => 'send', 'type' => 'action', 'position' => 0, 'config' => ['action_type' => 'noop', 'async' => true], 'next_key' => 'done'],
            ['key' => 'done', 'type' => 'action', 'position' => 1, 'config' => ['action_type' => 'noop'], 'next_key' => null],
        ]);

        $run = app(AutomationDispatcher::class)->dispatch('payment.succeeded', $owner, [])->first();

        $this->assertSame('waiting', $run->status->value);
        $this->assertSame('action', $run->waiting_on['type']);
        $this->assertDatabaseCount('agent_actions', 1);
        $this->assertSame('proposed', AgentAction::query()->first()->status->value);

        $this->artisan('agent-actions:process-due')->assertSuccessful();

        $this->assertSame('completed', $run->fresh()->status->value);
        $this->assertDatabaseCount('agent_actions', 2);
        $this->assertSame('executed', AgentAction::query()->orderBy('id')->first()->status->value);
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @param  array<int, array<string, mixed>>  $steps
     */
    private function automation(TestOwner $owner, array $attrs = [], array $steps = []): Automation
    {
        $automation = Automation::factory()->create(array_merge([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'trigger' => 'payment.succeeded',
            'status' => 'active',
        ], $attrs));

        foreach ($steps as $i => $step) {
            $automation->steps()->create(array_merge(['position' => $i], $step));
        }

        return $automation->load('steps');
    }
}
