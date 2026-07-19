<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('automations.tables.runs', 'automation_runs'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained(
                config('automations.tables.automations', 'automations')
            )->cascadeOnDelete();

            // Denormalized from the automation so a run can be listed and scoped
            // without a join.
            $table->morphs('owner');
            $table->nullableMorphs('subject', 'automation_runs_subject_index');

            $table->string('trigger');

            // The event that started the run, and the state accumulated as it
            // advances (variables collected, replies captured).
            $table->json('payload')->nullable();
            $table->json('state')->nullable();

            // The step graph frozen at start. The run walks this copy, so editing
            // the automation never disturbs a run already in flight.
            $table->json('definition')->nullable();

            // pending | running | waiting | completed | failed | cancelled
            $table->string('status')->default('pending');

            $table->unsignedInteger('automation_version')->default(1);

            // Where the run is parked. current_step_key is the next step to run;
            // waiting_on describes what resumes a waiting run (an event key or a
            // timer) and where to go next.
            $table->string('current_step_key')->nullable();
            $table->json('waiting_on')->nullable();
            $table->timestamp('resume_at')->nullable();

            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();

            $table->index(['owner_type', 'owner_id', 'status']);
            $table->index(['automation_id', 'status']);
            $table->index(['status', 'resume_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('automations.tables.runs', 'automation_runs'));
    }
};
