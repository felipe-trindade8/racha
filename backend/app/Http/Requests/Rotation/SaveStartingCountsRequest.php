<?php

namespace App\Http\Requests\Rotation;

use App\Models\Player;
use Illuminate\Foundation\Http\FormRequest;

class SaveStartingCountsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Only administrators manage players.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Player::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'players' => ['required', 'array'],
            'players.*.player_id' => ['required', 'integer', 'distinct', 'exists:players,id'],
            'players.*.first_half' => ['present', 'nullable', 'integer', 'between:0,999'],
            'players.*.second_half' => ['present', 'nullable', 'integer', 'between:0,999'],
        ];
    }
}
