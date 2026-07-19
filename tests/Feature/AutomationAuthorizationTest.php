<?php

namespace Tests\Feature;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Whilesmart\Automations\Models\Automation;
use Whilesmart\OwnerAccess\Contracts\OwnerAuthorizer;

class AutomationAuthorizationTest extends TestCase
{
    private const OWNER = 'App\\Models\\Workspace';

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(OwnerAuthorizer::class, new class implements OwnerAuthorizer
        {
            public function authorize(?Authenticatable $user, string $ownerType, mixed $ownerId): bool
            {
                return false;
            }

            public function scope(Builder $query, ?Authenticatable $user, string $ownerTypeColumn = 'owner_type', string $ownerIdColumn = 'owner_id'): Builder
            {
                return $query->whereRaw('0 = 1');
            }
        });
    }

    #[Test]
    public function store_is_forbidden_when_authorizer_denies(): void
    {
        $this->postJson('/api/automations', [
            'owner_type' => self::OWNER,
            'owner_id' => 1,
            'name' => 'Denied',
            'trigger' => 'payment.succeeded',
            'actions' => [['action_type' => 'noop']],
        ])->assertForbidden();

        $this->assertDatabaseCount('automations', 0);
    }

    #[Test]
    public function record_actions_are_forbidden_when_authorizer_denies(): void
    {
        $automation = Automation::factory()->withNoopStep()->create([
            'owner_type' => self::OWNER,
            'owner_id' => 1,
        ]);

        $this->getJson("/api/automations/{$automation->id}")->assertForbidden();
        $this->putJson("/api/automations/{$automation->id}", ['name' => 'x'])->assertForbidden();
        $this->deleteJson("/api/automations/{$automation->id}")->assertForbidden();
        $this->postJson("/api/automations/{$automation->id}/pause")->assertForbidden();
        $this->postJson("/api/automations/{$automation->id}/activate")->assertForbidden();
        $this->getJson("/api/automations/{$automation->id}/runs")->assertForbidden();

        $this->assertSame('active', $automation->fresh()->status->value);
    }

    #[Test]
    public function index_returns_nothing_when_scope_denies(): void
    {
        Automation::factory()->create([
            'owner_type' => self::OWNER,
            'owner_id' => 1,
        ]);

        $this->getJson('/api/automations')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 0);
    }
}
