<?php

namespace App\Http\Requests\Player;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SavePlayerLoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('manageLogin', $this->route('player')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The password is required only to create the login; when the player already
     * has one, omitting it keeps the current password.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $loginId = User::query()
            ->where('player_id', $this->route('player')?->id)
            ->value('id');

        return [
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($loginId)],
            'password' => [$loginId === null ? 'required' : 'nullable', 'string', Password::min(8)],
        ];
    }
}
