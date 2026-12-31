<?php

namespace App\Enums;

use App\Models\Position;

/**
 * How a team's six outfield starters line up, as defenders-midfielders-forwards.
 *
 * Slot 0 is the goalkeeper; the others follow from the defence to the attack.
 */
enum FormationEnum: string
{
    case TwoThreeOne = '2-3-1';
    case ThreeTwoOne = '3-2-1';
    case TwoTwoTwo = '2-2-2';
    case ThreeOneTwo = '3-1-2';
    case OneThreeTwo = '1-3-2';
    case TwoOneThree = '2-1-3';
    case FourOneOne = '4-1-1';

    /**
     * The code of the position played in the given slot.
     */
    public function positionCode(int $slot): string
    {
        [$defenders, $midfielders] = array_map(intval(...), explode('-', $this->value));

        return match (true) {
            $slot === 0 => Position::GOALKEEPER,
            $slot <= $defenders => 'DEF',
            $slot <= $defenders + $midfielders => 'MID',
            default => 'FWD',
        };
    }
}
