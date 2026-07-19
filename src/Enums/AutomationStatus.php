<?php

namespace Whilesmart\Automations\Enums;

enum AutomationStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';

    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
