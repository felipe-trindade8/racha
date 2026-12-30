<?php

namespace App\Enums;

enum GameMatchStatusEnum: string
{
    case Planned = 'planned';
    case Finished = 'finished';
    // Did not take place, for example because of rain.
    case Cancelled = 'cancelled';
}
