<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A player has at most one login. Users without a linked player are
     * unaffected: unique indexes allow repeated nulls.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unique('player_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['player_id']);
        });
    }
};
