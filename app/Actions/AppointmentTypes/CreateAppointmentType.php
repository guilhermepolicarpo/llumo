<?php

namespace App\Actions\AppointmentTypes;

use App\Models\AppointmentType;
use App\Models\Team;

class CreateAppointmentType
{
    /**
     * Create a new appointment type for the given team.
     *
     * @param  array{name: string, requires_record?: bool, daily_limit?: ?int, weekdays?: ?list<int>, weekday_times?: ?array<int, string>, uses_calendar?: bool, exclusive_day?: bool}  $attributes
     */
    public function handle(Team $team, array $attributes): AppointmentType
    {
        return $team->appointmentTypes()->create([
            'name' => trim($attributes['name']),
            'requires_record' => $attributes['requires_record'] ?? false,
            'daily_limit' => $attributes['daily_limit'] ?? null,
            'weekdays' => $attributes['weekdays'] ?? null,
            'weekday_times' => $attributes['weekday_times'] ?? null,
            'uses_calendar' => $attributes['uses_calendar'] ?? false,
            'exclusive_day' => $attributes['exclusive_day'] ?? false,
        ]);
    }
}
