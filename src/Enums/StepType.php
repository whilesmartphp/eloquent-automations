<?php

namespace Whilesmart\Automations\Enums;

enum StepType: string
{
    // Run a side effect through an agent-actions handler, then continue.
    case Action = 'action';

    // Park the run until an external event (a reply, an inbound message)
    // resumes it, or an optional timeout elapses.
    case Wait = 'wait';

    // Choose the next step by evaluating condition groups against the run's
    // payload and accumulated state.
    case Branch = 'branch';

    // Park the run on a timer, then continue when it elapses.
    case Delay = 'delay';

    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
