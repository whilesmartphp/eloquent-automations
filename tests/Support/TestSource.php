<?php

namespace Tests\Support;

use Illuminate\Database\Eloquent\Model;

class TestSource extends Model
{
    protected $table = 'test_sources';

    protected $guarded = ['id'];
}
