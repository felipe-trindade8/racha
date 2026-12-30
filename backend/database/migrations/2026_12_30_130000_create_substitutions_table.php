<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_match_team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_in_id')->constrained('players')->cascadeOnDelete();
            $table->foreignId('player_out_id')->constrained('players')->cascadeOnDelete();
            $table->timestamps();

            // Substitutions happen once, at half time: a player enters or
            // leaves a team at most one time per match.
            $table->unique(['game_match_team_id', 'player_in_id']);
            $table->unique(['game_match_team_id', 'player_out_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('substitutions');
    }
};
