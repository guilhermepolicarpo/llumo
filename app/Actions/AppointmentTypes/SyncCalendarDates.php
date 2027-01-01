<?php

namespace App\Actions\AppointmentTypes;

use App\Models\AppointmentTypeDate;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

class SyncCalendarDates
{
    /**
     * Make the given dates the only ones in the calendars of the team's types from today on. Past dates stay, and so do
     * the ones of types that no longer use a calendar.
     *
     * Appointments already scheduled are kept.
     *
     * @param  list<array{date: string, appointment_type_id: int}>  $dates
     * @return list<string> the dates, as "Y-m-d", added to the calendar of any type
     */
    public function handle(Team $team, array $dates): array
    {
        return DB::transaction(function () use ($team, $dates): array {
            $current = $team->calendarDates()->upcoming()->get()
                ->keyBy(fn (AppointmentTypeDate $date): string => "{$date->date->toDateString()} {$date->appointment_type_id}");

            $wanted = collect($dates)->keyBy(fn (array $date): string => "{$date['date']} {$date['appointment_type_id']}");

            AppointmentTypeDate::query()->whereKey($current->diffKeys($wanted)->modelKeys())->delete();

            $added = $wanted->diffKeys($current);
            $added->each(fn (array $date): AppointmentTypeDate => AppointmentTypeDate::query()->create($date));

            return array_values(array_unique($added->map(fn (array $date): string => $date['date'])->all()));
        });
    }
}
