<?php

namespace App\Actions\AppointmentTypes;

use App\Models\AppointmentType;
use Illuminate\Support\Facades\DB;

class UpdateAppointmentType
{
    /**
     * Update the given appointment type.
     *
     * A type that goes back to its calendar gets the dates it had, apart from the ones since given to a type it clashes with.
     *
     * @param  array{name: string, requires_record?: bool, daily_limit?: ?int, weekdays?: ?list<int>, weekday_times?: ?array<int, string>, uses_calendar?: bool, exclusive_day?: bool}  $attributes
     * @return int how many of the dates it had were dropped
     */
    public function handle(AppointmentType $appointmentType, array $attributes): int
    {
        return DB::transaction(function () use ($appointmentType, $attributes): int {
            $usedCalendar = $appointmentType->uses_calendar;

            $appointmentType->update([
                'name' => trim($attributes['name']),
                'requires_record' => $attributes['requires_record'] ?? false,
                'daily_limit' => $attributes['daily_limit'] ?? null,
                'weekdays' => $attributes['weekdays'] ?? null,
                'weekday_times' => $attributes['weekday_times'] ?? null,
                'uses_calendar' => $attributes['uses_calendar'] ?? false,
                'exclusive_day' => $attributes['exclusive_day'] ?? false,
            ]);

            return $appointmentType->uses_calendar && ! $usedCalendar ? $appointmentType->dropClashingDates() : 0;
        });
    }
}
