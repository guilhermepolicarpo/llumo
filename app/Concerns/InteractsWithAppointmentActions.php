<?php

namespace App\Concerns;

use App\Actions\Appointments\PerformAppointmentAction;
use App\Enums\AppointmentAction;
use App\Models\Appointment;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

trait InteractsWithAppointmentActions
{
    /**
     * Perform the action on the appointment and report the outcome with a toast.
     */
    protected function performAppointmentAction(PerformAppointmentAction $performAppointmentAction, Appointment $appointment, ?AppointmentAction $action): bool
    {
        abort_if($action === null, 404);

        Gate::authorize('perform', [$appointment, $action]);

        $toStatus = $action->toStatus($appointment);

        if (! $performAppointmentAction->handle($appointment, $action, Auth::user())) {
            Flux::toast(variant: 'danger', text: __('This action is no longer available for the appointment.'));

            return false;
        }

        Flux::toast(variant: 'success', text: __('Appointment moved to :status.', ['status' => $toStatus->label()]));

        return true;
    }

    /**
     * Go to the appointments list on the day of the appointment, so it can be seen there.
     */
    protected function redirectToAppointmentDay(Appointment $appointment): void
    {
        $this->redirectRoute('appointments.index', ['date' => $appointment->scheduled_on->toDateString()], navigate: true);
    }
}
