{{-- The match sheet, printed by MatchSheetService. Only what dompdf supports: tables, no flexbox. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Súmula {{ $date }}</title>
    <style>
        @page { margin: 9mm 10mm; }
        body { font-size: {{ $size }}pt; line-height: 1.15; color: #000; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        h1 { font-size: 1.8em; margin: 0; }
        h2 { font-size: 1.05em; margin: 1.1em 0 0.3em; }
        .lines td, .lines th { border: 0.5pt solid #000; padding: 0.28em 0.5em; height: 1.25em; text-align: left; vertical-align: middle; }
        .lines th { background: #e6e6e6; }
        .column { width: 50%; vertical-align: top; }
        .column.left { padding-right: 2mm; }
        .column.right { padding-left: 2mm; }
        .position { width: 3em; }
        .goals { width: 5em; font-size: 1.7em; font-weight: bold; text-align: center !important; }
        .team { font-size: 1.3em; font-weight: bold; }
        .versus { width: 2em; text-align: center !important; }
        .right-text { text-align: right !important; }
        .third { width: 33.3%; }
        .notes { border: 0.5pt solid #000; padding: 0.5em; min-height: 6em; }
        .names td { width: 33.3%; padding: 0.18em 0.5em; border-bottom: 0.5pt solid #999; }
        em { font-size: 0.9em; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td><h1>Súmula da partida</h1></td>
            <td class="right-text"><strong>{{ $date }}</strong>@if ($isCancelled) — CANCELADA @endif</td>
        </tr>
    </table>

    <h2>Placar</h2>
    <table class="lines">
        <tr>
            <td class="team right-text third">{{ $teams[0]['name'] }}</td>
            <td class="goals">{{ $teams[0]['result'] }}</td>
            <td class="versus">x</td>
            <td class="goals">{{ $teams[1]['result'] }}</td>
            <td class="team third">{{ $teams[1]['name'] }}</td>
        </tr>
    </table>

    <table>
        <tr>
            @foreach ($teams as $team)
                <td class="column {{ $loop->first ? 'left' : 'right' }}">
                    <h2>{{ $team['name'] }}</h2>
                    <table class="lines">
                        @foreach ($team['starters'] as $starter)
                            <tr>
                                <td class="position">{{ $starter['position'] ?? '' }}</td>
                                <td>{{ $starter['name'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            @endforeach
        </tr>
        <tr>
            <td class="column left">
                <h2>Reservas</h2>
                <table class="lines">
                    @foreach ($reserves as $reserve)
                        <tr><td>{{ $reserve }}</td></tr>
                    @endforeach
                </table>
            </td>
            <td class="column right">
                <h2>Substituições do intervalo</h2>
                <table class="lines">
                    <tr><th class="third">Entra</th><th class="third">Sai</th><th class="third">Time</th></tr>
                    @foreach ($substitutions as $substitution)
                        <tr>
                            <td>{{ $substitution['in'] ?? '' }}</td>
                            <td>{{ $substitution['out'] ?? '' }}</td>
                            <td>{{ $substitution['team'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    @foreach (['Presentes' => $present, 'Ausentes' => $missing] as $title => $players)
        <h2>{{ $title }} ({{ $players->count() }})</h2>
        <table class="names">
            @foreach ($players->chunk(3) as $chunk)
                <tr>
                    @foreach ($chunk->values()->pad(3, null) as $player)
                        <td>{{ $player['name'] ?? '' }}@if ($player['note'] ?? null) <em>({{ $player['note'] }})</em>@endif</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @endforeach

    <h2>Observações</h2>
    <div class="notes">{!! nl2br(e($notes)) !!}</div>
</body>
</html>
