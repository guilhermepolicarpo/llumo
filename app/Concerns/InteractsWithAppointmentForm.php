<?php

namespace App\Concerns;

use App\Enums\AppointmentMode;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\AppointmentType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

trait InteractsWithAppointmentForm
{
    use InteractsWithAssistedPersonPicker;
    use ParsesFormDates;

    public string $appointmentTypeId = '';

    public string $mode = AppointmentMode::InPerson->value;

    public string $reason = '';

    public string $scheduledOn = '';

    public string $notes = '';

    /**
     * Get the current team's appointment types for the type select.
     *
     * @return Collection<int, AppointmentType>
     */
    #[Computed]
    public function appointmentTypes(): Collection
    {
        return Auth::user()->currentTeam->appointmentTypes()->withCalendars()->orderBy('name')->get(['id', 'team_id', 'name', 'requires_record', 'daily_limit', 'weekdays', 'uses_calendar', 'exclusive_day']);
    }

    /**
     * Get how many appointments of the chosen type the chosen date already has, and how many places are left.
     *
     * Empty when the type does not take place on that date, as the form warns about it instead.
     *
     * @return array{count: int, limit: ?int, remaining: ?int, type: string, date: string}|null
     */
    #[Computed]
    public function scheduledDayOccupancy(): ?array
    {
        $appointmentType = $this->chosenAppointmentType();
        $scheduledOn = $this->dateFrom($this->scheduledOn);

        if ($appointmentType === null || $scheduledOn === null || ! $appointmentType->isOfferedOn($scheduledOn)) {
            return null;
        }

        return $appointmentType->occupancyOn($scheduledOn, $this->editedAppointment()?->id);
    }

    /**
     * Get why the chosen type cannot be scheduled on the chosen date, with the next dates of its calendar to pick from.
     *
     * It only warns, without keeping the form from being saved, while the appointment being edited stays as it was scheduled.
     *
     * @return array{message: string, blocks: bool, dates: list<string>}|null
     */
    #[Computed]
    public function scheduledDayBlock(): ?array
    {
        $appointmentType = $this->chosenAppointmentType();
        $scheduledOn = $this->dateFrom($this->scheduledOn);
        $message = $scheduledOn === null ? null : $appointmentType?->blockedReasonOn($scheduledOn);

        return $message === null ? null : [
            'message' => $message,
            'blocks' => ! $this->editedAppointment()?->isScheduledAs($scheduledOn, $appointmentType->id),
            'dates' => $appointmentType->upcomingDates(4),
        ];
    }

    /**
     * Get the types that only take place on some weekdays, keyed by id, for the form to warn about the date right away.
     *
     * @return array<string, array{weekdays: list<int>, hint: string, warning: string}>
     */
    #[Computed]
    public function weekdayRestrictedAppointmentTypes(): array
    {
        return $this->appointmentTypes
            ->filter(fn (AppointmentType $appointmentType): bool => $appointmentType->hasWeekdays())
            ->mapWithKeys(fn (AppointmentType $appointmentType): array => [(string) $appointmentType->id => [
                'weekdays' => $appointmentType->weekdays->map(fn (Weekday $weekday): int => $weekday->value)->values()->all(),
                'hint' => __('Only on :weekdays.', ['weekdays' => $appointmentType->weekdaysLabel()]),
                'warning' => $appointmentType->notOfferedWarning(),
            ]])
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    #[Computed]
    public function modes(): array
    {
        return AppointmentMode::options();
    }

    /**
     * Select an appointment type just created from the create modal.
     */
    #[On('appointment-type-created')]
    public function appointmentTypeCreated(int $appointmentTypeId): void
    {
        unset($this->appointmentTypes);

        $this->appointmentTypeId = (string) $appointmentTypeId;
        $this->resetValidation('appointmentTypeId');
    }

    private function chosenAppointmentType(): ?AppointmentType
    {
        return $this->appointmentTypes->firstWhere('id', (int) $this->appointmentTypeId);
    }

    /**
     * Get the appointment being edited, which does not take a place on the chosen date and may stay on its own.
     */
    protected function editedAppointment(): ?Appointment
    {
        return null;
    }

    /**
     * Map validated form data to the attribute shape expected by the create/update actions.
     *
     * @param  array<string, mixed>  $validated
     * @return array{appointment_type_id: int, assisted_person_id: int, mode: string, reason: ?string, scheduled_on: string, notes: ?string}
     */
    protected function appointmentAttributes(array $validated): array
    {
        return [
            'appointment_type_id' => (int) $validated['appointmentTypeId'],
            'assisted_person_id' => (int) $validated['assistedPersonId'],
            'mode' => $validated['mode'],
            'reason' => $validated['reason'] ?? null,
            'scheduled_on' => $validated['scheduledOn'],
            'notes' => $validated['notes'],
        ];
    }
}
