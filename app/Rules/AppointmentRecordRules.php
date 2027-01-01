<?php

namespace App\Rules;

use App\Enums\AppointmentMode;
use App\Enums\AppointmentStatus;
use App\Enums\Catalog;
use App\Models\Appointment;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class AppointmentRecordRules
{
    /**
     * Get the validation rules used to validate the record filled for the given appointment, which may ask this
     * center to schedule the infiltration removal.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string|object>>
     */
    public static function all(Appointment $appointment, bool $schedulesRemoval): array
    {
        $team = $appointment->team;
        $followUpDate = 'date_format:Y-m-d,Y-m-d H:i';
        $afterAppointment = 'after_or_equal:'.$appointment->scheduled_on->addDay()->toDateString();

        return [
            'mentorId' => ['required', ...CatalogRules::entryId($team, Catalog::Mentor)],
            'fluidicRemedyIds' => ['array', 'required_with:fluidInstructions'],
            'fluidicRemedyIds.*' => CatalogRules::entryId($team, Catalog::FluidicRemedy),
            'fluidInstructions' => ['nullable', 'string', 'max:500'],
            'guidanceIds' => ['array'],
            'guidanceIds.*' => CatalogRules::entryId($team, Catalog::Guidance),
            'guidanceDetails' => ['array'],
            'guidanceDetails.*' => ['nullable', 'string', 'max:100'],
            ...static::passPrescriptions($appointment),
            'infiltrationSite' => ['nullable', 'required_with:infiltrationRemoveAt', 'string', 'max:150'],
            'infiltrationRemoveAt' => ['nullable', Rule::requiredIf($schedulesRemoval), $followUpDate, $afterAppointment, ...($schedulesRemoval ? [static::removalDateAvailable($appointment)] : [])],
            'scheduleRemoval' => ['boolean'],
            'removalAppointmentTypeId' => [Rule::excludeIf(! $schedulesRemoval), 'required', ...static::appointmentTypeId($appointment)],
            'returnAt' => ['nullable', $followUpDate, $afterAppointment, static::returnDateAvailable($appointment)],
            'returnAppointmentTypeId' => ['exclude_without:returnAt', 'required', ...static::appointmentTypeId($appointment)],
            'observations' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Get the validation rules used to validate the passes prescribed on the record, with the days of the remote ones.
     *
     * A row without a pass type records nothing: it is the blank row the form starts with, or one added and left empty.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string|object>>
     */
    public static function passPrescriptions(Appointment $appointment): array
    {
        $givenRemotely = 'exclude_unless:passPrescriptions.*.mode,'.AppointmentMode::Remote->value;

        return [
            'passPrescriptions' => ['array'],
            'passPrescriptions.*' => ['exclude_without:passPrescriptions.*.pass_type_id'],
            'passPrescriptions.*.pass_type_id' => ['required', ...CatalogRules::entryId($appointment->team, Catalog::PassType), new DistinctPassPrescription],
            'passPrescriptions.*.quantity' => ['required', 'integer', 'between:1,99'],
            'passPrescriptions.*.mode' => AppointmentRules::mode(),
            'passPrescriptions.*.dates' => [$givenRemotely, 'array', new RemotePassDates],
            'passPrescriptions.*.dates.*' => [$givenRemotely, 'nullable', 'date_format:Y-m-d', 'after:'.$appointment->scheduled_on->toDateString()],
        ];
    }

    /**
     * Get the rule that keeps the infiltration removal off the dates its type cannot be scheduled on.
     */
    protected static function removalDateAvailable(Appointment $appointment): AppointmentDateAvailable
    {
        return new AppointmentDateAvailable(
            $appointment->team,
            'removalAppointmentTypeId',
            fn (CarbonInterface $day, int $appointmentTypeId): bool => static::keepsRemovalSchedule($appointment, $day, $appointmentTypeId),
        );
    }

    /**
     * Get the rule that keeps the return off the dates its type cannot be scheduled on.
     */
    protected static function returnDateAvailable(Appointment $appointment): AppointmentDateAvailable
    {
        return new AppointmentDateAvailable(
            $appointment->team,
            'returnAppointmentTypeId',
            fn (CarbonInterface $day, int $appointmentTypeId): bool => static::keepsReturnSchedule($appointment, $day, $appointmentTypeId),
        );
    }

    /**
     * Determine whether saving the infiltration removal leaves the schedule as it is, as SyncAppointmentRecordFollowUps does.
     */
    public static function keepsRemovalSchedule(Appointment $appointment, CarbonInterface $day, int $appointmentTypeId): bool
    {
        return self::keepsFollowUp($appointment, $appointment->record?->infiltrationRemovalAppointment, $day, $appointmentTypeId);
    }

    /**
     * Determine whether saving the return leaves the schedule as it is, as SyncAppointmentRecordFollowUps does: besides an
     * unchanged follow-up, a return day already saved without an appointment does not schedule one.
     */
    public static function keepsReturnSchedule(Appointment $appointment, CarbonInterface $day, int $appointmentTypeId): bool
    {
        $record = $appointment->record;

        if ($record !== null && $record->returnAppointment === null && $record->return_at?->isSameDay($day)) {
            return true;
        }

        return self::keepsFollowUp($appointment, $record?->returnAppointment, $day, $appointmentTypeId);
    }

    /**
     * Determine whether a follow-up does not take a new place on the day: it already left the schedule, it stays where it
     * is, or the assisted person already has an appointment of the type on the day.
     */
    private static function keepsFollowUp(Appointment $appointment, ?Appointment $followUp, CarbonInterface $day, int $appointmentTypeId): bool
    {
        if ($followUp !== null && ($followUp->status !== AppointmentStatus::Scheduled || $followUp->isScheduledAs($day, $appointmentTypeId))) {
            return true;
        }

        return $appointment->team->appointments()
            ->sameDayAs($appointment->assisted_person_id, $appointmentTypeId, $day, $followUp?->id)
            ->exists();
    }

    /**
     * Get the validation rules used to validate the type of a follow-up appointment.
     *
     * @return array<int, ValidationRule|array<mixed>|string|object>
     */
    protected static function appointmentTypeId(Appointment $appointment): array
    {
        return [
            'integer',
            Rule::exists('appointment_types', 'id')->where('team_id', $appointment->team_id)->withoutTrashed(),
        ];
    }
}
