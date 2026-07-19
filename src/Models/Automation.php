<?php

namespace Whilesmart\Automations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Whilesmart\Automations\Database\Factories\AutomationFactory;
use Whilesmart\Automations\Enums\AutomationStatus;

class Automation extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'draft',
        'version' => 1,
    ];

    protected $casts = [
        'conditions' => 'array',
        'metadata' => 'array',
        'status' => AutomationStatus::class,
        'version' => 'integer',
    ];

    public function getTable(): string
    {
        return config('automations.tables.automations', 'automations');
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The specific resource this rule is bound to (a form, a channel, a
     * product). Null when it applies to every subject of its trigger.
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function steps(): HasMany
    {
        return $this->hasMany(config('automations.models.step', AutomationStep::class))
            ->orderBy('position');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(config('automations.models.run', AutomationRun::class));
    }

    public function isActive(): bool
    {
        return $this->status === AutomationStatus::Active;
    }

    /**
     * The step a run enters on: the lowest-positioned step.
     */
    public function entryStep(): ?AutomationStep
    {
        return $this->steps->first();
    }

    public function stepByKey(string $key): ?AutomationStep
    {
        return $this->steps->firstWhere('key', $key);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', AutomationStatus::Active->value);
    }

    public function scopeForTrigger(Builder $query, string $trigger): Builder
    {
        return $query->where('trigger', $trigger);
    }

    public function scopeForOwnerKey(Builder $query, string $ownerType, mixed $ownerId): Builder
    {
        return $query->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId);
    }

    /**
     * Rules that concern the given subject: those bound to exactly this subject,
     * plus the unbound ones that apply to every subject of the trigger.
     */
    public function scopeForSubject(Builder $query, ?string $subjectType, mixed $subjectId): Builder
    {
        if ($subjectType === null || $subjectId === null) {
            return $query->whereNull('subject_type');
        }

        return $query->where(function (Builder $q) use ($subjectType, $subjectId) {
            $q->whereNull('subject_type')
                ->orWhere(function (Builder $inner) use ($subjectType, $subjectId) {
                    $inner->where('subject_type', $subjectType)
                        ->where('subject_id', $subjectId);
                });
        });
    }

    protected static function newFactory(): AutomationFactory
    {
        return AutomationFactory::new();
    }
}
