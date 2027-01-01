<?php

namespace App\Actions\AppointmentTypes;

use App\Models\AppointmentType;
use Illuminate\Support\Facades\DB;

class DeleteAppointmentType
{
    public function __construct(private RemoveAppointmentTypeCalendar $removeAppointmentTypeCalendar) {}

    /**
     * Delete the given appointment type, releasing the dates reserved for it to the other types.
     */
    public function handle(AppointmentType $appointmentType): void
    {
        DB::transaction(function () use ($appointmentType): void {
            $this->removeAppointmentTypeCalendar->handle($appointmentType);

            $appointmentType->delete();
        });
    }
}
