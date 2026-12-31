<?php

namespace App\Services;

use App\Enums\AttendanceArrivalEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\GameMatchStatusEnum;
use App\Enums\PlayerStatusEnum;
use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\GameMatchTeam;
use App\Models\Player;
use App\Models\TeamPlayer;
use Dompdf\Dompdf;
use Illuminate\Support\Collection;

/**
 * Builds the match sheet the group takes to the field: one A4 page, with blank
 * lines for whatever is not known yet.
 *
 * It goes around on paper, so it never has phones, ratings or payments.
 */
class MatchSheetService
{
    /**
     * Text sizes to try, in points, until everything fits the page, and whether
     * the notes keep their line breaks: running them together keeps the text
     * larger when they have many short lines.
     */
    private const ATTEMPTS = [[9, true], [8, true], [7, true], [8, false], [7, false], [6, false], [5, false]];

    private const BLANK_RESERVES = 6;

    private const BLANK_SUBSTITUTIONS = 6;

    /** The Brazilian abbreviations of the positions, as on the screen. */
    private const POSITIONS = ['GK' => 'GOL', 'DEF' => 'DEF', 'MID' => 'MEI', 'FWD' => 'ATA'];

    /**
     * The sheet as the content of a PDF file.
     */
    public function pdf(GameMatch $match): string
    {
        $data = $this->data($match);

        foreach (self::ATTEMPTS as [$size, $keepsBreaks]) {
            $notes = $keepsBreaks ? $data['notes'] : preg_replace('/\s*\R\s*/u', ' / ', trim($data['notes'] ?? ''));
            // The bundled font, since the built-in ones lack some accents.
            $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'defaultPaperSize' => 'a4']);
            $pdf->loadHtml(view('match-sheet', [...$data, 'notes' => $notes, 'size' => $size])->render());
            $pdf->render();

            if ($pdf->getCanvas()->get_page_count() === 1) {
                break;
            }
        }

        return $pdf->output();
    }

    /**
     * What the sheet shows; see resources/views/match-sheet.blade.php.
     *
     * @return array<string, mixed>
     */
    public function data(GameMatch $match): array
    {
        $match->load([
            'attendances.player:id,name,nickname',
            'teams.teamPlayers.player:id,name,nickname',
            'teams.teamPlayers.position:id,code',
            'teams.substitutions',
        ]);

        $teams = collect([$match->team_a_id, $match->team_b_id])->map(fn (int $id) => $match->teams->find($id));
        $rows = $teams->flatMap(fn (GameMatchTeam $team) => $team->teamPlayers);
        $starters = $rows->where('is_starter', true)->pluck('player_id');
        $noShows = $match->attendances->where('arrival', AttendanceArrivalEnum::Absent)->pluck('player_id');

        $names = $match->attendances->concat($rows)->mapWithKeys(
            fn (Attendance|TeamPlayer $row): array => [$row->player_id => $this->name($row->player)],
        );
        $present = $match->attendances
            ->where('confirmed', true)
            ->where('status', AttendanceStatusEnum::Available)
            ->pluck('player_id')
            ->merge($rows->pluck('player_id'))
            ->unique()
            ->diff($noShows);
        $substitutions = $teams->flatMap(fn (GameMatchTeam $team): Collection => $team->substitutions
            ->toBase()
            ->map(fn ($substitution): array => [
                'team' => $team->team_name,
                'in' => $names->get($substitution->player_in_id),
                'out' => $names->get($substitution->player_out_id),
            ]));

        return [
            'date' => $match->date->format('d/m/Y'),
            'isCancelled' => $match->status === GameMatchStatusEnum::Cancelled,
            'teams' => $teams->map(fn (GameMatchTeam $team): array => [
                'name' => $team->team_name,
                'result' => $team->result,
                'starters' => $this->padded($this->starters($team), GameMatchTeam::MAX_STARTERS),
            ]),
            // Nobody is a reserve until the teams are made.
            'reserves' => $this->padded(
                $starters->isEmpty() ? collect() : $this->sorted($present->diff($starters)->map(fn (int $id) => $names[$id])),
                self::BLANK_RESERVES,
            ),
            'substitutions' => $this->padded($substitutions, self::BLANK_SUBSTITUTIONS),
            'present' => $present
                ->map(fn (int $id): array => [
                    'name' => $names[$id],
                    'note' => $this->arrival($match, $match->attendances->firstWhere('player_id', $id)),
                ])
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values(),
            'missing' => $this->missing($match, $present),
            'notes' => $match->notes,
        ];
    }

    /**
     * The starters from the goal to the attack.
     *
     * @return Collection<int, array{position: string|null, name: string}>
     */
    private function starters(GameMatchTeam $team): Collection
    {
        return $team->teamPlayers
            ->toBase()
            ->where('is_starter', true)
            ->sortBy(fn (TeamPlayer $row): array => [$row->slot ?? PHP_INT_MAX, $row->position_id ?? PHP_INT_MAX, $row->id])
            ->map(fn (TeamPlayer $row): array => [
                'position' => self::POSITIONS[$row->position?->code] ?? $row->position?->code,
                'name' => $this->name($row->player),
            ])
            ->values();
    }

    /**
     * On time is what everyone is until told otherwise, so it only means something
     * once the match is over.
     */
    private function arrival(GameMatch $match, ?Attendance $attendance): ?string
    {
        return match (true) {
            $attendance?->arrival === AttendanceArrivalEnum::Late => 'atrasado',
            $attendance !== null && $match->status === GameMatchStatusEnum::Finished => 'no horário',
            default => null,
        };
    }

    /**
     * Who is not there and why: no-shows, who said so and the members who did not
     * answer.
     *
     * @param  Collection<int, int>  $present
     * @return Collection<int, array{name: string, note: string}>
     */
    private function missing(GameMatch $match, Collection $present): Collection
    {
        $answered = $match->attendances->toBase()->whereNotIn('player_id', $present)->map(
            fn (Attendance $attendance): array => [
                'name' => $this->name($attendance->player),
                'note' => match (true) {
                    $attendance->arrival === AttendanceArrivalEnum::Absent => 'faltou',
                    $attendance->status === AttendanceStatusEnum::Injured => 'lesionado',
                    default => 'não vai',
                },
            ],
        );
        $silent = Player::query()
            ->where('status', PlayerStatusEnum::Active)
            ->where('is_guest', false)
            ->joinedBy($match->date)
            ->whereNotIn('id', $present->merge($match->attendances->pluck('player_id')))
            ->get(['id', 'name', 'nickname'])
            ->toBase()
            ->map(fn (Player $player): array => ['name' => $this->name($player), 'note' => 'sem resposta']);

        return $answered->concat($silent)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    private function name(Player $player): string
    {
        return $player->nickname ?? $player->name;
    }

    /**
     * @param  Collection<int, string>  $names
     * @return Collection<int, string>
     */
    private function sorted(Collection $names): Collection
    {
        return $names->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Fill the list up with blank lines to be written by hand.
     *
     * @param  Collection<int, mixed>  $items
     * @return Collection<int, mixed>
     */
    private function padded(Collection $items, int $size): Collection
    {
        return $items->pad($size, null);
    }
}
