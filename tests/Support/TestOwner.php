<?php

namespace Tests\Support;

use Illuminate\Database\Eloquent\Model;
use Whilesmart\Automations\Traits\HasAutomations;

class TestOwner extends Model
{
    use HasAutomations;

    protected $table = 'test_owners';

    protected $guarded = ['id'];
}
