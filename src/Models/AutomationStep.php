<?php

namespace Whilesmart\Automations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Whilesmart\Automations\Enums\StepType;

class AutomationStep extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'config' => 'array',
        'type' => StepType::class,
        'position' => 'integer',
    ];

    public function getTable(): string
    {
        return config('automations.tables.steps', 'automation_steps');
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(config('automations.models.automation', Automation::class));
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return data_get($this->config ?? [], $key, $default);
    }
}
