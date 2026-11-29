<?php

namespace App\Listeners;

use App\Events\Appointments\AppointmentCanceled;
use App\Events\Appointments\AppointmentReassigned;
use App\Events\Appointments\AppointmentRescheduled;
use App\Events\Appointments\AppointmentScheduled;
use App\Notifications\Appointments\AppointmentCanceledNotification;
use App\Notifications\Appointments\AppointmentRescheduledNotification;
use App\Notifications\Appointments\AppointmentScheduledNotification;

/**
 * Tells the assisted person about the changes to their appointments.
 *
 * It runs right away, since it only hands the notifications to the queue, one job per channel.
 */
class NotifyAssistedPersonOfAppointmentChanges
{
    public function handleAppointmentScheduled(AppointmentScheduled $event): void
    {
        $event->appointment->assistedPerson->notify(new AppointmentScheduledNotification($event->appointment));
    }

    public function handleAppointmentRescheduled(AppointmentRescheduled $event): void
    {
        $event->appointment->assistedPerson->notify(new AppointmentRescheduledNotification(
            $event->appointment,
            $event->previous->scheduled_on,
            $event->previous->appointmentType->name,
            $event->previous->mode,
        ));
    }

    /**
     * The person the appointment was taken from learns it was canceled, and the one it now belongs to that it was scheduled.
     */
    public function handleAppointmentReassigned(AppointmentReassigned $event): void
    {
        $event->previous->assistedPerson->notify(new AppointmentCanceledNotification(
            $event->appointment,
            $event->previous->scheduled_on,
            $event->previous->appointmentType->name,
        ));
        $event->appointment->assistedPerson->notify(new AppointmentScheduledNotification($event->appointment));
    }

    public function handleAppointmentCanceled(AppointmentCanceled $event): void
    {
        $event->appointment->assistedPerson->notify(new AppointmentCanceledNotification($event->appointment));
    }
}
