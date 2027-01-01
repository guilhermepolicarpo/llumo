<?php

use App\Actions\Appointments\PerformAppointmentAction;
use App\Actions\Appointments\UpdateAppointment;
use App\Concerns\InteractsWithAppointmentActions;
use App\Concerns\InteractsWithAppointmentForm;
use App\Concerns\ReturnsToAppointmentsList;
use App\Enums\AppointmentAction;
use App\Models\Appointment;
use App\Rules\AppointmentRules;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    use InteractsWithAppointmentActions;
    use InteractsWithAppointmentForm;
    use ReturnsToAppointmentsList;

    public Appointment $appointment;

    public function mount(Appointment $appointment): void
    {
        Gate::authorize('update', $appointment);

        $this->appointment = $appointment;

        $this->appointmentTypeId = (string) $appointment->appointment_type_id;
        $this->mode = $appointment->mode->value;
        $this->reason = $appointment->reason ?? '';
        $this->assistedPersonId = $appointment->assisted_person_id;
        $this->scheduledOn = $appointment->scheduled_on->toDateString();
        $this->notes = $appointment->notes ?? '';

        $this->rememberAppointmentsList($appointment->scheduled_on->toDateString());
    }

    public function updateAppointment(UpdateAppointment $updateAppointment): void
    {
        Gate::authorize('update', $this->appointment);

        $validated = $this->validate(AppointmentRules::all($this->appointment->team, $this->appointment));

        $updateAppointment->handle($this->appointment, $this->appointmentAttributes($validated));

        Flux::toast(variant: 'success', text: __('Appointment updated.'));

        $this->redirectToAppointmentDay($this->appointment);
    }

    /**
     * Perform the action on this appointment and leave the edit page, which only applies while it is scheduled.
     */
    #[On('appointment-action-confirmed')]
    public function perform(PerformAppointmentAction $performAppointmentAction, int $appointmentId, ?AppointmentAction $action): void
    {
        abort_unless($appointmentId === $this->appointment->id, 404);

        if ($this->performAppointmentAction($performAppointmentAction, $this->appointment, $action)) {
            $this->redirectToAppointmentsList();
        }
    }

    public function appointmentDeleted(): void
    {
        $this->redirectToAppointmentsList();
    }

    /**
     * The appointment being edited does not take a place on its own date.
     */
    protected function occupancyExceptAppointmentId(): ?int
    {
        return $this->appointment->id;
    }

    /**
     * The appointment being edited may stay on a date that was reserved for another type after it was scheduled.
     */
    protected function keepsSchedule(CarbonInterface $scheduledOn, int $appointmentTypeId): bool
    {
        return $this->appointment->isScheduledAs($scheduledOn, $appointmentTypeId);
    }

    public function render()
    {
        return $this->view()->title(__('Edit appointment'));
    }
}; ?>

<section class="w-full">
    <x-page-header :heading="__('Edit appointment')" :subheading="__('Update the details of this appointment')" :back-href="route('appointments.index', $listParameters)" :back-label="__('Appointments')">
        <x-pages::appointments.action-buttons :appointment="$appointment" :edit-as="null" :list-parameters="$listParameters" menu-first />
    </x-page-header>

    <form wire:submit="updateAppointment" class="max-w-xl space-y-6">
        <x-pages::appointments.form
            :appointment-types="$this->appointmentTypes"
            :weekday-restricted-types="$this->weekdayRestrictedAppointmentTypes"
            :day-occupancy="$this->scheduledDayOccupancy"
            :day-block="$this->scheduledDayBlock"
            :modes="$this->modes"
            :selected-assisted-person="$this->selectedAssistedPerson"
            :assisted-person-search="$assistedPersonSearch"
            :assisted-person-suggestions="$this->assistedPersonSuggestions"
        />

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('appointments.index', $listParameters)" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button variant="primary" type="submit" data-test="appointment-save-button">
                {{ __('Save changes') }}
            </flux:button>
        </div>
    </form>

    <livewire:appointments.create-appointment-type-modal />
    <livewire:appointments.create-assisted-person-modal />
    <livewire:appointments.confirm-appointment-action-modal />
    <livewire:appointments.delete-appointment-modal @appointment-deleted="appointmentDeleted" />
</section>
