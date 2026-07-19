<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('automations.tables.steps', 'automation_steps'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained(
                config('automations.tables.automations', 'automations')
            )->cascadeOnDelete();

            // Stable slug unique within the automation. Steps reference each
            // other by key (next_key, branch targets) so the graph survives
            // reordering and re-authoring.
            $table->string('key');
            $table->string('name')->nullable();

            // action | wait | branch | delay
            $table->string('type');

            // Type-specific payload: an action's {action_type, payload}, a wait's
            // {on, timeout_seconds, timeout_next_key}, a branch's {branches[],
            // default_next_key}, a delay's {seconds}.
            $table->json('config')->nullable();

            // The default next step after this one. Null ends the flow. A branch
            // step chooses among its own targets and ignores this.
            $table->string('next_key')->nullable();

            // Display / traversal order; the lowest-position step is the entry.
            $table->unsignedInteger('position')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['automation_id', 'key']);
            $table->index(['automation_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('automations.tables.steps', 'automation_steps'));
    }
};
