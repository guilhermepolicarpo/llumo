<?php

namespace App\Actions\AppointmentTypes;

use App\Models\AppointmentTypeDate;
use App\Models\Team;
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
            $reserved = $team->appointmentTypeDates()
                ->where('date', '>=', today()->toDateString())
                ->get()
                ->keyBy(fn (AppointmentTypeDate $reserved): string => $reserved->date->toDateString());

            $team->appointmentTypeDates()->whereKey($reserved->diffKeys($typeIdsByDate)->modelKeys())->delete();

            $newDates = [];

            foreach ($typeIdsByDate as $date => $appointmentTypeId) {
                $current = $reserved->get($date);

                if ($current?->appointment_type_id === $appointmentTypeId) {
                    continue;
                }

                if ($current !== null) {
                    $current->update(['appointment_type_id' => $appointmentTypeId]);
                } else {
                    $team->appointmentTypeDates()->create(['date' => $date, 'appointment_type_id' => $appointmentTypeId]);
                }

                $newDates[] = $date;
            }

            return $newDates;
        });
    }
}
