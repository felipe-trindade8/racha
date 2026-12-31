<?php

namespace App\Http\Requests\Matches;

use App\Enums\FormationEnum;
use App\Models\GameMatchTeam;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveLineupRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * The lineup is a match write, so this reuses the `update` ability.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('gameMatch')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Players without a slot wait on the bench. That the teams and players
     * belong to the match is checked by LineupService.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'teams' => ['required', 'array', 'size:2'],
            'teams.*.id' => ['required', 'integer', 'distinct'],
            'teams.*.formation' => ['required', Rule::enum(FormationEnum::class)],
            'teams.*.players' => ['present', 'array'],
            'teams.*.players.*.player_id' => ['required', 'integer', 'distinct'],
            'teams.*.players.*.slot' => ['present', 'nullable', 'integer', 'between:0,'.(GameMatchTeam::MAX_STARTERS - 1)],
        ];
    }
}
