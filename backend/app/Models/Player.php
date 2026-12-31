<?php

namespace App\Models;

use App\Enums\PlayerStatusEnum;
use Carbon\CarbonInterface;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

#[Fillable(['name', 'nickname', 'shirt_number', 'rating', 'status', 'is_guest', 'joined_at', 'first_half_served', 'second_half_served', 'phone'])]
class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['is_guest' => false];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PlayerStatusEnum::class,
            'is_guest' => 'boolean',
            'joined_at' => 'date',
        ];
    }

    /**
     * Constrain the rating to the 1-5 range at the model layer.
     *
     * @return Attribute<int, int>
     */
    protected function rating(): Attribute
    {
        return Attribute::make(
            set: function (int $value): int {
                if ($value < 1 || $value > 5) {
                    throw new InvalidArgumentException('The rating must be between 1 and 5.');
                }

                return $value;
            },
        );
    }

    /**
     * Whether the player was already in the group on the given day. Without a
     * joining date, the day they were registered counts.
     */
    public function hadJoinedBy(CarbonInterface $day): bool
    {
        return ($this->joined_at ?? $this->created_at) < $day->endOfDay();
    }

    /**
     * Only the players already in the group on the given day; see hadJoinedBy().
     *
     * @param  Builder<Player>  $query
     */
    #[Scope]
    protected function joinedBy(Builder $query, CarbonInterface $day): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereDate('joined_at', '<=', $day)
            ->orWhere(fn (Builder $query) => $query
                ->whereNull('joined_at')
                ->where('created_at', '<', $day->endOfDay())));
    }

    /**
     * The positions this player can play.
     *
     * @return BelongsToMany<Position, $this>
     */
    public function positions(): BelongsToMany
    {
        return $this->belongsToMany(Position::class, 'player_positions');
    }

    /**
     * The financial transactions associated with this player.
     *
     * @return HasMany<FinancialTransaction, $this>
     */
    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class);
    }

    /**
     * The attendance records of this player across matches.
     *
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}
