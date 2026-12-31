<?php

use App\Http\Controllers\Api\V1\Attendance\IndexAttendanceController;
use App\Http\Controllers\Api\V1\Attendance\StoreAttendanceController;
use App\Http\Controllers\Api\V1\Attendance\UpdateAttendanceArrivalController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\UpdatePasswordController;
use App\Http\Controllers\Api\V1\Finance\CashFlowController;
use App\Http\Controllers\Api\V1\Finance\GenerateMonthlyPaymentsController;
use App\Http\Controllers\Api\V1\Finance\IndexFinancialTransactionController;
use App\Http\Controllers\Api\V1\Finance\StoreFinancialTransactionController;
use App\Http\Controllers\Api\V1\Finance\UpdateFinancialTransactionController;
use App\Http\Controllers\Api\V1\Finance\UpdateFinancialTransactionStatusController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Matches\CancelGameMatchController;
use App\Http\Controllers\Api\V1\Matches\GameMatchHistoryController;
use App\Http\Controllers\Api\V1\Matches\GenerateGameMatchTeamsController;
use App\Http\Controllers\Api\V1\Matches\IndexGameMatchController;
use App\Http\Controllers\Api\V1\Matches\MatchSheetController;
use App\Http\Controllers\Api\V1\Matches\RecordGameMatchScoreController;
use App\Http\Controllers\Api\V1\Matches\ReopenGameMatchController;
use App\Http\Controllers\Api\V1\Matches\SaveLineupController;
use App\Http\Controllers\Api\V1\Matches\SaveMatchNotesController;
use App\Http\Controllers\Api\V1\Matches\SaveSubstitutionsController;
use App\Http\Controllers\Api\V1\Matches\ShowGameMatchController;
use App\Http\Controllers\Api\V1\Matches\StoreGameMatchController;
use App\Http\Controllers\Api\V1\Matches\SuggestSubstitutionsController;
use App\Http\Controllers\Api\V1\Matches\UpdateGameMatchController;
use App\Http\Controllers\Api\V1\Players\AbsenceWarningsController;
use App\Http\Controllers\Api\V1\Players\IndexPlayerController;
use App\Http\Controllers\Api\V1\Players\SavePlayerLoginController;
use App\Http\Controllers\Api\V1\Players\ShowPlayerController;
use App\Http\Controllers\Api\V1\Players\ShowPlayerLoginController;
use App\Http\Controllers\Api\V1\Players\StorePlayerController;
use App\Http\Controllers\Api\V1\Players\UpdatePlayerController;
use App\Http\Controllers\Api\V1\Players\UpdatePlayerStatusController;
use App\Http\Controllers\Api\V1\Positions\IndexPositionController;
use App\Http\Controllers\Api\V1\Reports\MatchesReportController;
use App\Http\Controllers\Api\V1\Reports\MonthlyPaymentsReportController;
use App\Http\Controllers\Api\V1\Reports\PlayersReportController;
use App\Http\Controllers\Api\V1\Rotation\SaveStartingCountsController;
use App\Http\Controllers\Api\V1\Rotation\ShowRotationController;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;

Scramble::registerUiRoute('documentation');
Scramble::registerJsonSpecificationRoute('documentation.json');

Route::prefix('v1')->group(function (): void {
    Route::get('health', HealthController::class);

    Route::post('auth/login', LoginController::class);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/logout', LogoutController::class);
        Route::get('auth/me', MeController::class);
        Route::put('auth/password', UpdatePasswordController::class);

        Route::get('positions', IndexPositionController::class);

        Route::get('players', IndexPlayerController::class);
        Route::post('players', StorePlayerController::class);
        Route::get('players/absence-warnings', AbsenceWarningsController::class);
        Route::get('players/{player}', ShowPlayerController::class);
        Route::put('players/{player}', UpdatePlayerController::class);
        Route::patch('players/{player}/status', UpdatePlayerStatusController::class);
        Route::get('players/{player}/login', ShowPlayerLoginController::class);
        Route::put('players/{player}/login', SavePlayerLoginController::class);

        Route::get('matches', IndexGameMatchController::class);
        Route::get('matches/history', GameMatchHistoryController::class);
        Route::post('matches', StoreGameMatchController::class);
        Route::get('matches/{gameMatch}', ShowGameMatchController::class);
        Route::put('matches/{gameMatch}', UpdateGameMatchController::class);
        Route::get('matches/{gameMatch}/sheet', MatchSheetController::class);
        Route::put('matches/{gameMatch}/notes', SaveMatchNotesController::class);
        Route::patch('matches/{gameMatch}/score', RecordGameMatchScoreController::class);
        Route::patch('matches/{gameMatch}/cancel', CancelGameMatchController::class);
        Route::patch('matches/{gameMatch}/reopen', ReopenGameMatchController::class);
        Route::post('matches/{gameMatch}/teams/generate', GenerateGameMatchTeamsController::class);
        Route::put('matches/{gameMatch}/lineup', SaveLineupController::class);
        Route::get('matches/{gameMatch}/substitutions/suggestion', SuggestSubstitutionsController::class);
        Route::put('matches/{gameMatch}/substitutions', SaveSubstitutionsController::class);
        Route::get('matches/{gameMatch}/attendance', IndexAttendanceController::class);
        Route::post('matches/{gameMatch}/attendance', StoreAttendanceController::class);
        Route::patch('matches/{gameMatch}/attendance/{attendance}/arrival', UpdateAttendanceArrivalController::class)
            ->scopeBindings();

        Route::get('rotation', ShowRotationController::class);
        Route::put('rotation/starting-counts', SaveStartingCountsController::class);

        Route::get('reports/monthly-payments', MonthlyPaymentsReportController::class);
        Route::get('reports/players', PlayersReportController::class);
        Route::get('reports/matches', MatchesReportController::class);

        Route::post('financial-transactions/monthly-payments', GenerateMonthlyPaymentsController::class);
        Route::get('financial-transactions/cash-flow', CashFlowController::class);
        Route::get('financial-transactions', IndexFinancialTransactionController::class);
        Route::post('financial-transactions', StoreFinancialTransactionController::class);
        Route::put('financial-transactions/{financialTransaction}', UpdateFinancialTransactionController::class);
        Route::patch('financial-transactions/{financialTransaction}/status', UpdateFinancialTransactionStatusController::class);
    });
});
