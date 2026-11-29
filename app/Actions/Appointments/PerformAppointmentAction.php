<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentAction;
use App\Events\Appointments\AppointmentCanceled;
use App\Events\Appointments\AppointmentScheduled;
use App\Models\Appointment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PerformAppointmentAction
{
    /**
     * Move the appointment to the next status of its attendance flow.
     *
     * Returns false when the action no longer applies, e.g. because someone else already moved the appointment.
     * Canceling or reopening it is announced once the change is committed, so the assisted person can be told.
     */
    public function handle(Appointment $appointment, AppointmentAction $action, User $user): bool
    {
        return DB::transaction(function () use ($appointment, $action, $user): bool {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if (! $action->isAvailableFor($appointment)) {
                return false;
            }

            $appointment->update($action->attributes($appointment, $user));

            match ($action) {
                AppointmentAction::Cancel => AppointmentCanceled::dispatch($appointment),
                AppointmentAction::Reopen => AppointmentScheduled::dispatch($appointment),
                default => null,
            };

            return true;
        });
    }
}
