<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;

class SaveSubstitutionsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Substitutions are a match write, so this reuses the `update` ability.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('gameMatch')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * An empty list clears the substitutions. That each pair belongs to the
     * same team's bench and starters is checked by SubstitutionService.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'substitutions' => ['present', 'array'],
            'substitutions.*.player_in_id' => ['required', 'integer', 'distinct'],
            'substitutions.*.player_out_id' => ['required', 'integer', 'distinct'],
        ];
    }
}
