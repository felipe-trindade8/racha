<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;

class SaveMatchNotesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Notes are a match write, so this reuses the `update` ability.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('gameMatch')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Empty notes clear them. The status does not matter: a cancelled match, for
     * example, gets the reason written after the fact.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'notes' => ['present', 'nullable', 'string', 'max:2000'],
        ];
    }
}
