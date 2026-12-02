<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentAction;
use App\Enums\AppointmentStatus;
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
     * Canceling it, or reopening a canceled one, is announced once the change is committed, so the assisted person can be
     * told; reopening a no-show is not, since the person was never told it changed.
     */
    public function handle(Appointment $appointment, AppointmentAction $action, User $user): bool
    {
        return DB::transaction(function () use ($appointment, $action, $user): bool {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if (! $action->isAvailableFor($appointment)) {
                return false;
            }

            $wasCanceled = $appointment->status === AppointmentStatus::Canceled;

            if (! $appointment->update($action->attributes($appointment, $user))) {
                return false;
            }

            match (true) {
                $action === AppointmentAction::Cancel => AppointmentCanceled::dispatch($appointment),
                $action === AppointmentAction::Reopen && $wasCanceled => AppointmentScheduled::dispatch($appointment),
                default => null,
            };

            return true;
        });
    }
}
