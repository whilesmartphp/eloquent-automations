<?php

namespace Whilesmart\Automations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Whilesmart\Automations\Enums\RunStatus;
use Whilesmart\Automations\Support\FlowStep;

class AutomationRun extends Model
{
    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected $casts = [
        'payload' => 'array',
        'state' => 'array',
        'definition' => 'array',
        'waiting_on' => 'array',
        'status' => RunStatus::class,
        'automation_version' => 'integer',
        'resume_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('automations.tables.runs', 'automation_runs');
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(config('automations.models.automation', Automation::class));
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function isWaiting(): bool
    {
        return $this->status === RunStatus::Waiting;
    }

    /**
     * Resolve a step from the frozen definition this run walks.
     */
    public function stepByKey(?string $key): ?FlowStep
    {
        if ($key === null) {
            return null;
        }

        foreach ($this->definition ?? [] as $step) {
            if (($step['key'] ?? null) === $key) {
                return new FlowStep($step);
            }
        }

        return null;
    }

    public function entryStepKey(): ?string
    {
        return data_get($this->definition ?? [], '0.key');
    }

    public function scopeForOwnerKey(Builder $query, string $ownerType, mixed $ownerId): Builder
    {
        return $query->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId);
    }

    /**
     * Runs parked on a timer whose moment has arrived.
     */
    public function scopeDueForResume(Builder $query): Builder
    {
        return $query->where('status', RunStatus::Waiting->value)
            ->whereNotNull('resume_at')
            ->where('resume_at', '<=', now());
    }
}
