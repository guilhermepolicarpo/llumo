<?php

namespace App\Actions\AppointmentTypes;

use App\Models\AppointmentTypeDate;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

class UpdateCalendarDates
{
    /**
     * Add and remove the given dates from the calendars of the team's types. The other dates are left as they are, as
     * someone else may have set them meanwhile.
     *
     * Appointments already scheduled are kept.
     *
     * @param  list<array{date: string, appointment_type_id: int|numeric-string}>  $added
     * @param  list<array{date: string, appointment_type_id: int|numeric-string}>  $removed
     * @return list<string> the dates, as "Y-m-d", added to the calendar of any type
     */
    public function handle(Team $team, array $added, array $removed): array
    {
        return DB::transaction(function () use ($team, $added, $removed): array {
            $current = $team->calendarDates()->upcoming()->get()->toBase()
                ->keyBy(fn (AppointmentTypeDate $date): string => "{$date->date->toDateString()} {$date->appointment_type_id}");

            $rowKey = fn (array $row): string => "{$row['date']} {$row['appointment_type_id']}";

            AppointmentTypeDate::query()->whereKey($current->only(array_map($rowKey, $removed))->pluck('id'))->delete();

            $new = collect($added)->keyBy($rowKey)->diffKeys($current);
            AppointmentTypeDate::query()->fillAndInsert($new->values()->all());

            return array_values(array_unique($new->map(fn (array $row): string => $row['date'])->all()));
        });
    }
}
