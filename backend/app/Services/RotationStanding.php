<?php

namespace App\Services;

/**
 * Where a player stands in the rotation scale; see RotationService.
 */
class RotationStanding
{
    /**
     * The days the player served each half, oldest first.
     *
     * @var array<int, list<string>>
     */
    public array $dates = [RotationService::FIRST_HALF => [], RotationService::SECOND_HALF => []];

    /** Whether the player sat out a half in the last match they attended, for any reason. */
    public bool $satOutLast = false;

    /**
     * @param  array<int, int>  $base  how many times each half counts as served before the first recorded match
     */
    public function __construct(public readonly array $base) {}

    public function served(int $half): int
    {
        return $this->base[$half] + count($this->dates[$half]);
    }

    /**
     * Compares players, the lowest sitting the half out first: who did not sit out
     * last time, then who served it fewer times, then longest ago. Equal turns are
     * left to the draw.
     *
     * @return array{int, int, string}
     */
    public function turn(int $half): array
    {
        return [$this->satOutLast ? 1 : 0, $this->served($half), array_last($this->dates[$half]) ?? ''];
    }
}
