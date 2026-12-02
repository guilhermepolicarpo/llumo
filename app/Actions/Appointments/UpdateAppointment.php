<?php

namespace App\Actions\Appointments;

use App\Concerns\NormalizesAppointmentAttributes;
use App\Events\Appointments\AppointmentReassigned;
use App\Events\Appointments\AppointmentRescheduled;
use App\Models\Appointment;

class UpdateAppointment
{
    use NormalizesAppointmentAttributes;

    /**
     * Update an existing appointment.
     *
     * Handing it to another assisted person, or moving it to another date, type, or mode, is announced so the people
     * concerned can be told; changing only its reason or notes is not.
     *
     * @param  array{appointment_type_id: int, assisted_person_id: int, mode: string, reason?: ?string, scheduled_on: string, notes?: ?string}  $attributes
     */
    public function handle(Appointment $appointment, array $attributes): Appointment
    {
        $previous = clone $appointment;

        $appointment->update($this->attributesToPersist($attributes));
        $appointment->unsetRelation('assistedPerson')->unsetRelation('appointmentType');

        if ($appointment->wasChanged('assisted_person_id')) {
            AppointmentReassigned::dispatch($appointment, $previous);
        } elseif ($appointment->wasChanged(['scheduled_on', 'appointment_type_id', 'mode'])) {
            AppointmentRescheduled::dispatch($appointment, $previous);
        }

        return $appointment;
    }
}
