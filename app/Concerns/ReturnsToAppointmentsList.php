<?php

namespace App\Concerns;

use App\Models\Appointment;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

/**
 * Leave an appointment page for the list it was opened from: the pending one or a day.
 */
trait ReturnsToAppointmentsList
{
    /**
     * The route parameters of the list the page was opened from.
     *
     * @var array{pending: int}|array{date: string}
     */
    #[Locked]
    public array $listParameters = [];

    /**
     * Remember the list named in the link that opened the page, the pending one or a day, even a past one. Links from
     * elsewhere name none, so the given day ('Y-m-d') is used.
     */
    protected function rememberAppointmentsList(string $defaultDate): void
    {
        if (request()->boolean('pending')) {
            $this->listParameters = ['pending' => 1];

            return;
        }

        $listed = Validator::make(request()->query(), ['date' => ['required', 'date_format:Y-m-d']])->valid();

        $this->listParameters = ['date' => $listed['date'] ?? $defaultDate];
    }

    protected function redirectToAppointmentsList(): void
    {
        $this->redirectRoute('appointments.index', $this->listParameters, navigate: true);
    }

    /**
     * Go to the list on the day of the appointment, so what was just saved can be seen there.
     */
    protected function redirectToAppointmentDay(Appointment $appointment): void
    {
        $this->redirectRoute('appointments.index', ['date' => $appointment->scheduled_on->toDateString()], navigate: true);
    }
}
