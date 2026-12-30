<?php

namespace App\Services;

use App\Enums\RoleEnum;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Manages the login (user account) linked to a player.
 *
 * A player has at most one login, so saving creates it the first time and
 * updates it afterwards.
 */
class PlayerLoginService
{
    /**
     * The user columns exposed for a player's login.
     *
     * @var list<string>
     */
    private const DEFAULT_COLUMNS = ['id', 'player_id', 'email', 'created_at', 'updated_at'];

    /**
     * Return the login linked to the player, or null when there is none.
     */
    public function find(Player $player): ?User
    {
        return User::query()
            ->where('player_id', $player->id)
            ->first(self::DEFAULT_COLUMNS);
    }

    /**
     * Create the player's login or update the existing one.
     *
     * Setting a new password on an existing login revokes its tokens, so whoever
     * was signed in with the old one has to sign in again.
     */
    public function save(Player $player, string $email, ?string $password): User
    {
        return DB::transaction(function () use ($player, $email, $password): User {
            $user = $this->find($player);

            if ($user === null) {
                return User::create([
                    'name' => $player->name,
                    'email' => $email,
                    'password' => $password,
                    'role' => RoleEnum::Player,
                    'player_id' => $player->id,
                ]);
            }

            $user->update(['email' => $email]);

            if ($password !== null) {
                $user->update(['password' => $password]);
                $user->tokens()->delete();
            }

            return $user;
        });
    }
}
