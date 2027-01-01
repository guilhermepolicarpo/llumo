<?php

namespace App\Actions\AppointmentTypes;

use App\Models\AppointmentTypeDate;
use App\Models\Team;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SyncReservedDates
{
    /**
     * Make the given dates the only ones the team reserves from today on, each for one appointment type. Past dates stay.
     *
     * Appointments already scheduled on them are kept.
     *
     * @param  array<string, int>  $typeIdsByDate  the appointment type ids, keyed by "Y-m-d"
     * @return list<string> the dates that were not reserved for their type before
     */
    public function handle(Team $team, array $typeIdsByDate): array
    {
        return DB::transaction(function () use ($team, $typeIdsByDate): array {
            $reserved = $team->appointmentTypeDates()->upcoming()->get();

            $newTypeIdsByDate = array_diff_assoc($typeIdsByDate, $reserved
                ->mapWithKeys(fn (AppointmentTypeDate $reserved): array => [$reserved->date->toDateString() => $reserved->appointment_type_id])
                ->all());

            $keptDates = array_diff_key($typeIdsByDate, $newTypeIdsByDate);

            // The dates given to another type are released first, as a team reserves each date only once.
            $team->appointmentTypeDates()
                ->whereKey($reserved->reject(fn (AppointmentTypeDate $reserved): bool => isset($keptDates[$reserved->date->toDateString()]))->modelKeys())
                ->delete();

            $team->appointmentTypeDates()->createMany(Arr::map(
                $newTypeIdsByDate,
                fn (int $appointmentTypeId, string $date): array => ['date' => $date, 'appointment_type_id' => $appointmentTypeId],
            ));

            return array_keys($newTypeIdsByDate);
        });
    }
}
