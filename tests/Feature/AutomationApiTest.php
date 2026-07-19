<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestOwner;
use Tests\TestCase;
use Whilesmart\Automations\AutomationDispatcher;
use Whilesmart\Automations\Models\Automation;

class AutomationApiTest extends TestCase
{
    private const OWNER = 'App\\Models\\Workspace';

    #[Test]
    public function it_creates_an_automation_from_a_step_graph(): void
    {
        $this->postJson('/api/automations', [
            'owner_type' => self::OWNER,
            'owner_id' => 1,
            'name' => 'Welcome flow',
            'trigger' => 'whatsapp.message_received',
            'status' => 'active',
            'steps' => [
                ['key' => 'ask', 'type' => 'action', 'config' => ['action_type' => 'whatsapp.send'], 'next_key' => 'wait'],
                ['key' => 'wait', 'type' => 'wait', 'config' => ['on' => 'whatsapp.reply'], 'next_key' => null],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.trigger', 'whatsapp.message_received')
            ->assertJsonPath('data.version', 1)
            ->assertJsonCount(2, 'data.steps')
            ->assertJsonPath('data.steps.0.key', 'ask');

        $this->assertDatabaseCount('automation_steps', 2);
    }

    #[Test]
    public function it_expands_the_actions_shorthand_into_linear_steps(): void
    {
        $response = $this->postJson('/api/automations', [
            'owner_type' => self::OWNER,
            'owner_id' => 1,
            'name' => 'Email on payment',
            'trigger' => 'payment.succeeded',
            'actions' => [
                ['action_type' => 'outreach.dispatch', 'payload' => ['channel' => 'mail']],
                ['action_type' => 'webhook.send'],
            ],
        ])->assertCreated()
            ->assertJsonCount(2, 'data.steps')
            ->assertJsonPath('data.steps.0.next_key', 'step_1')
            ->assertJsonPath('data.steps.1.next_key', null);

        $this->assertSame('action', $response->json('data.steps.0.type'));
    }

    #[Test]
    public function it_rejects_a_definition_with_neither_steps_nor_actions(): void
    {
        $this->postJson('/api/automations', [
            'owner_type' => self::OWNER,
            'owner_id' => 1,
            'name' => 'Empty',
            'trigger' => 'payment.succeeded',
        ])->assertStatus(422)->assertJsonValidationErrors(['steps', 'actions']);
    }

    #[Test]
    public function updating_the_definition_bumps_the_version_and_replaces_steps(): void
    {
        $automation = Automation::factory()->withNoopStep()->create([
            'owner_type' => self::OWNER,
            'owner_id' => 1,
        ]);

        $this->putJson("/api/automations/{$automation->id}", [
            'name' => 'Renamed',
            'actions' => [
                ['action_type' => 'a'],
                ['action_type' => 'b'],
            ],
        ])->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.version', 2)
            ->assertJsonCount(2, 'data.steps');

        $this->assertDatabaseCount('automation_steps', 2);
    }

    #[Test]
    public function it_pauses_and_activates_an_automation(): void
    {
        $automation = Automation::factory()->create([
            'owner_type' => self::OWNER,
            'owner_id' => 1,
        ]);

        $this->postJson("/api/automations/{$automation->id}/pause")
            ->assertOk()->assertJsonPath('data.status', 'paused');

        $this->postJson("/api/automations/{$automation->id}/activate")
            ->assertOk()->assertJsonPath('data.status', 'active');
    }

    #[Test]
    public function it_deletes_an_automation(): void
    {
        $automation = Automation::factory()->create([
            'owner_type' => self::OWNER,
            'owner_id' => 1,
        ]);

        $this->deleteJson("/api/automations/{$automation->id}")->assertOk();

        $this->assertSoftDeleted('automations', ['id' => $automation->id]);
    }

    #[Test]
    public function it_filters_by_owner_and_trigger(): void
    {
        Automation::factory()->create(['owner_type' => self::OWNER, 'owner_id' => 1, 'trigger' => 'payment.succeeded']);
        Automation::factory()->create(['owner_type' => self::OWNER, 'owner_id' => 1, 'trigger' => 'form.submitted']);

        $this->getJson('/api/automations?owner_type='.urlencode(self::OWNER).'&owner_id=1&trigger=form.submitted')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.trigger', 'form.submitted');
    }

    #[Test]
    public function it_lists_registered_triggers(): void
    {
        $this->getJson('/api/automations/triggers')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'payment.succeeded')
            ->assertJsonPath('data.0.label', 'Payment succeeded');
    }

    #[Test]
    public function it_lists_the_runs_of_an_automation_for_audit(): void
    {
        $owner = TestOwner::create();
        $automation = Automation::factory()->withNoopStep()->create([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
        ]);

        app(AutomationDispatcher::class)->dispatch('payment.succeeded', $owner, ['amount' => 10]);

        $this->getJson("/api/automations/{$automation->id}/runs")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.status', 'completed');
    }
}
