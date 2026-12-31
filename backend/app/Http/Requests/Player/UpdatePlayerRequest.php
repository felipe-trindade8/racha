<?php

namespace App\Http\Requests\Player;

use App\Enums\PlayerStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlayerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('player')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Every field is optional so the request supports partial updates; the
     * constraints still apply to any field that is present. Players edit their
     * own record, but the shirt number, rating, status, guest flag and joining
     * date are administrator-only, like the status transition.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $adminOnly = Rule::prohibitedIf(! ($this->user()?->can('updateStatus', $this->route('player')) ?? false));

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:255'],
            'shirt_number' => ['sometimes', $adminOnly, 'nullable', 'integer', 'between:1,99'],
            'rating' => ['sometimes', $adminOnly, 'required', 'integer', 'between:1,5'],
            'status' => ['sometimes', $adminOnly, 'required', Rule::enum(PlayerStatusEnum::class)],
            'is_guest' => ['sometimes', $adminOnly, 'boolean'],
            'joined_at' => ['sometimes', $adminOnly, 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:255'],
            'position_ids' => ['sometimes', 'array'],
            'position_ids.*' => ['integer', 'distinct', 'exists:positions,id'],
        ];
    }
}
