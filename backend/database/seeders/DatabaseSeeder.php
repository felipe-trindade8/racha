<?php

namespace Database\Seeders;

use App\Models\Player;
use App\Models\Position;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->administrator()->create([
            'name' => 'Administrador',
            'email' => 'admin@example.com',
        ]);

        $this->call(PositionSeeder::class);

        $positions = Position::all();

        Player::factory()
            ->count(20)
            ->create()
            ->each(function (Player $player) use ($positions): void {
                $player->positions()->attach(
                    $positions->random(rand(1, 2))->pluck('id'),
                );
            });

        // A player login for exercising the player role in development and E2E.
        $player = Player::factory()->create(['name' => 'Seeded Player']);

        User::factory()->create([
            'name' => 'Jogador',
            'email' => 'player@example.com',
            'player_id' => $player->id,
        ]);
    }
}
