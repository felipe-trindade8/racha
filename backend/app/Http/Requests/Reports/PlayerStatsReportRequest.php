<?php

namespace App\Http\Requests\Reports;

use App\Models\Player;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlayerStatsReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * The reports cover every player, so they reuse the `viewAny` ability.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Player::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the query parameters.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'to' => [
                'sometimes',
                'nullable',
                'date_format:Y-m',
                Rule::when($this->filled('from'), ['after_or_equal:from']),
            ],
        ];
    }
}
