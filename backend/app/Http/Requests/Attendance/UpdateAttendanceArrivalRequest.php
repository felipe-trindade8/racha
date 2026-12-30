<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceArrivalEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAttendanceArrivalRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Arrivals decide the lineups, so this reuses the match `update` ability.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('gameMatch')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'arrival' => ['required', Rule::enum(AttendanceArrivalEnum::class)],
        ];
    }
}
