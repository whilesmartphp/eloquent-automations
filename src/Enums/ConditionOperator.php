<?php

namespace Whilesmart\Automations\Enums;

enum ConditionOperator: string
{
    case Equals = 'eq';
    case NotEquals = 'neq';
    case GreaterThan = 'gt';
    case GreaterThanOrEqual = 'gte';
    case LessThan = 'lt';
    case LessThanOrEqual = 'lte';
    case In = 'in';
    case NotIn = 'not_in';
    case Contains = 'contains';
    case Exists = 'exists';

    public static function values(): array
    {
        return array_map(fn (self $o) => $o->value, self::cases());
    }
}
