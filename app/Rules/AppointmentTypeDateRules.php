<?php

namespace App\Rules;

use App\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class AppointmentTypeDateRules
{
    /**
     * Get the validation rules used to validate the upcoming dates the given team reserves, each for one of its types.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string|object>>
     */
    public static function all(Team $team): array
    {
        return [
            'dates' => ['array', 'max:1000'],
            'dates.*.date' => ['required', 'distinct', 'date_format:Y-m-d', 'after_or_equal:today'],
            'dates.*.appointment_type_id' => ['required', 'integer', Rule::in($team->appointmentTypes()->pluck('id'))],
        ];
    }
}
