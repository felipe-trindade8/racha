<?php

namespace App\Models;

use App\Enums\AttendanceArrivalEnum;
use App\Enums\AttendanceStatusEnum;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['player_id', 'game_match_id', 'status', 'confirmed', 'arrival'])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AttendanceStatusEnum::class,
            'confirmed' => 'boolean',
            'arrival' => AttendanceArrivalEnum::class,
            'was_overdue' => 'boolean',
        ];
    }

    /**
     * The player this attendance record belongs to.
     *
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * The match this attendance record belongs to.
     *
     * @return BelongsTo<GameMatch, $this>
     */
    public function gameMatch(): BelongsTo
    {
        return $this->belongsTo(GameMatch::class);
    }
}
