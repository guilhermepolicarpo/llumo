<?php

namespace App\Rules;

use App\Enums\AppointmentTypeSchedule;
use App\Enums\Weekday;
use App\Models\AppointmentType;
use App\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class AppointmentTypeRules
{
    /**
     * Get the validation rules used to validate an appointment type's name for the given team, ignoring the type being edited.
     *
     * @return array<int, ValidationRule|array<mixed>|string|object>
     */
    public static function name(Team $team, ?AppointmentType $ignore = null): array
    {
        return [
            'required',
            'string',
            'max:100',
            Rule::unique('appointment_types', 'name')->where('team_id', $team->id)->withoutTrashed()->ignore($ignore),
        ];
    }

    /**
     * Get the validation rules used to validate whether an appointment type is attended by filling a record.
     *
     * @return array<int, ValidationRule|array<mixed>|string|object>
     */
    public static function requiresRecord(): array
    {
        return ['boolean'];
    }

    /**
     * Get the validation rules used to validate how many appointments of a type fit in a day.
     *
     * @return array<int, ValidationRule|array<mixed>|string|object>
     */
    public static function dailyLimit(): array
    {
        return ['nullable', 'integer', 'between:1,999'];
    }

    /**
     * Get the validation rules used to validate how the days of an appointment type are chosen, which for the type being
     * edited must not break the calendars already set.
     *
     * @return array<int, ValidationRule|array<mixed>|string|object>
     */
    public static function schedule(?AppointmentType $appointmentType = null): array
    {
        return [
            'required',
            Rule::enum(AppointmentTypeSchedule::class),
            ...($appointmentType !== null ? [new CalendarWithoutClash($appointmentType)] : []),
        ];
    }

    /**
     * Get the validation rules used to validate whether the dates of an appointment type take no other type with a record.
     *
     * @return array<int, ValidationRule|array<mixed>|string|object>
     */
    public static function exclusiveDay(): array
    {
        return ['boolean'];
    }

    /**
     * Get the validation rules used to validate the weekdays on which appointments of a type take place, and the time
     * the assisted person must be at the center on each of them.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string|object>>
     */
    public static function weekdays(): array
    {
        return [
            'weekdays' => ['array', 'required_if:schedule,'.AppointmentTypeSchedule::Weekdays->value],
            'weekdays.*' => ['distinct', Rule::enum(Weekday::class)],
            'weekdayTimes' => ['array'],
            'weekdayTimes.*' => ['nullable', 'date_format:H:i'],
        ];
    }
}
