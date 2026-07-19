<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('automations.tables.automations', 'automations'), function (Blueprint $table) {
            $table->id();
            $table->morphs('owner');

            // Optional scope to a specific resource the trigger concerns: a form,
            // a WhatsApp channel, a product. Null means the rule applies to every
            // subject of its trigger for this owner.
            $table->nullableMorphs('subject', 'automations_subject_index');

            $table->string('name');
            $table->text('description')->nullable();

            // The event key a fired event carries (e.g. 'payment.succeeded',
            // 'whatsapp.message_received').
            $table->string('trigger');

            // Gate clauses evaluated (AND) against the fired event payload before
            // a run starts. Empty means the rule starts on every event.
            $table->json('conditions')->nullable();

            $table->string('status')->default('draft');

            // Bumped when the definition changes; each run records the version it
            // started under so an in-flight run is unaffected by later edits.
            $table->unsignedInteger('version')->default(1);

            $table->json('metadata')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_type', 'owner_id', 'status']);
            $table->index(['owner_type', 'owner_id', 'trigger', 'status'], 'automations_owner_trigger_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('automations.tables.automations', 'automations'));
    }
};
