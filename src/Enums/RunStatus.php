<?php

namespace Whilesmart\Automations\Enums;

enum RunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Waiting = 'waiting';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
