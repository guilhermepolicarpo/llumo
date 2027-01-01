<?php

namespace App\Actions\AppointmentTypes;

use App\Models\AppointmentType;

class RemoveAppointmentTypeCalendar
{
    /**
     * Release every date reserved for the given type, past ones too, so it can be scheduled on any other day again.
     */
    public function handle(AppointmentType $appointmentType): void
    {
        $appointmentType->dates()->delete();
    }
}
