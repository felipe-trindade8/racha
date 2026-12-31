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
        Schema::table('game_match_teams', function (Blueprint $table) {
            $table->string('formation')->nullable()->after('team_name');
        });

        Schema::table('team_players', function (Blueprint $table) {
            // The starter's place in the formation, 0 being the goalkeeper; null
            // on the bench or until the lineup is arranged.
            $table->unsignedTinyInteger('slot')->nullable()->after('position_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('team_players', function (Blueprint $table) {
            $table->dropColumn('slot');
        });

        Schema::table('game_match_teams', function (Blueprint $table) {
            $table->dropColumn('formation');
        });
    }
};
