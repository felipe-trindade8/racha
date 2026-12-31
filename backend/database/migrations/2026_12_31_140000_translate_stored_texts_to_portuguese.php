<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Translates the texts the application itself wrote to the database, so existing
 * rows match the ones created from now on.
 */
return new class extends Migration
{
    private const MONTHLY_PAYMENT = ['Monthly payment ', 'Mensalidade '];

    private const POSITIONS = [
        'GK' => ['Goalkeeper', 'Goleiro'],
        'DEF' => ['Defender', 'Defensor'],
        'MID' => ['Midfielder', 'Meio-campista'],
        'FWD' => ['Forward', 'Atacante'],
    ];

    /** The names the match form suggests. */
    private const TEAMS = [['Blue', 'Azul'], ['Red', 'Vermelho']];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->translate(0, 1);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->translate(1, 0);
    }

    private function translate(int $from, int $to): void
    {
        // Overdue payments are found by this prefix, followed by the month.
        DB::table('financial_transactions')
            ->where('description', 'like', self::MONTHLY_PAYMENT[$from].'____-__')
            ->update(['description' => DB::raw(sprintf(
                "REPLACE(description, '%s', '%s')",
                self::MONTHLY_PAYMENT[$from],
                self::MONTHLY_PAYMENT[$to],
            ))]);

        foreach (self::POSITIONS as $code => $names) {
            DB::table('positions')
                ->where('code', $code)
                ->where('name', $names[$from])
                ->update(['name' => $names[$to]]);
        }

        foreach (self::TEAMS as $names) {
            DB::table('game_match_teams')
                ->where('team_name', $names[$from])
                ->update(['team_name' => $names[$to]]);
        }
    }
};
