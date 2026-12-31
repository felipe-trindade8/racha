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
        Schema::table('players', function (Blueprint $table) {
            // How many times each half was served before the system; null when unknown.
            $table->unsignedSmallInteger('first_half_served')->nullable()->after('joined_at');
            $table->unsignedSmallInteger('second_half_served')->nullable()->after('first_half_served');
        });

        Schema::table('game_matches', function (Blueprint $table) {
            // Decides the ties of the scale, and who sat out the first half because of it.
            $table->unsignedInteger('draw_seed')->nullable()->after('status');
            $table->json('drawn_out')->nullable()->after('draw_seed');
        });

        Schema::table('attendances', function (Blueprint $table) {
            // Could not play because of an overdue payment when the match was finished.
            $table->boolean('was_overdue')->default(false)->after('arrival');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendances', fn (Blueprint $table) => $table->dropColumn('was_overdue'));
        Schema::table('game_matches', fn (Blueprint $table) => $table->dropColumn(['draw_seed', 'drawn_out']));
        Schema::table('players', fn (Blueprint $table) => $table->dropColumn(['first_half_served', 'second_half_served']));
    }
};
