<?php

namespace App\Http\Controllers\Api\V1\Matches;

use App\Http\Controllers\Controller;
use App\Models\GameMatch;
use App\Services\MatchSheetService;
use Dedoc\Scramble\Attributes\Response as ResponseDoc;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class MatchSheetController extends Controller
{
    public function __construct(private readonly MatchSheetService $matchSheetService) {}

    /**
     * The match sheet as a PDF file, for administrators to print or share.
     */
    #[ResponseDoc(200, 'The PDF file.', mediaType: 'application/pdf', type: 'string', format: 'binary')]
    public function __invoke(GameMatch $gameMatch): Response
    {
        Gate::authorize('update', $gameMatch);

        return response($this->matchSheetService->pdf($gameMatch), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"sumula-{$gameMatch->date->toDateString()}.pdf\"",
        ]);
    }
}
