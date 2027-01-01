<?php

namespace App\Rules;

use App\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class AppointmentTypeDateRules
{
    /**
     * Get the validation rules used to validate the upcoming dates of the calendars of the given team's types.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string|object>>
     */
    public static function all(Team $team): array
    {
        $calendarTypes = $team->appointmentTypes()->usingCalendar()->get(['id', 'requires_record', 'exclusive_day']);

        return [
            'dates' => ['array', 'max:1000', new CompatibleCalendarTypes($calendarTypes)],
            'dates.*.date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'dates.*.appointment_type_id' => ['required', 'integer', Rule::in($calendarTypes->modelKeys())],
        ];
    }
}
