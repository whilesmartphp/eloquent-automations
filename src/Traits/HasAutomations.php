<?php

namespace Whilesmart\Automations\Traits;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Whilesmart\Automations\Models\Automation;

trait HasAutomations
{
    public function automations(): MorphMany
    {
        return $this->morphMany(config('automations.models.automation', Automation::class), 'owner');
    }
}
