<?php

namespace App\Livewire\Forms;

use App\Enums\AppointmentTypeSchedule;
use App\Enums\Weekday;
use App\Models\AppointmentType;
use App\Models\Team;
use App\Rules\AppointmentTypeRules;
use Livewire\Attributes\Locked;
use Livewire\Form;

class AppointmentTypeForm extends Form
{
    /**
     * The appointment type being edited, none when creating one.
     */
    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public bool $requiresRecord = false;

    public string $dailyLimit = '';

    /**
     * How the days on which appointments of the type take place are chosen.
     */
    public string $schedule = AppointmentTypeSchedule::AnyDay->value;

    /**
     * Whether no other type with a record takes place on the dates of the type's calendar.
     */
    public bool $exclusiveDay = false;

    /**
     * The weekdays on which appointments of the type take place, when it is scheduled by weekday.
     *
     * @var list<string>
     */
    public array $weekdays = [];

    /**
     * The time, as "H:i", at which the assisted person must be at the center on each weekday, keyed by weekday number.
     * Every weekday has a key, so the time inputs never bind into an empty list.
     *
     * @var array<int, string>
     */
    public array $weekdayTimes = [1 => '', 2 => '', 3 => '', 4 => '', 5 => '', 6 => '', 7 => ''];

    /**
     * Fill the form with the given appointment type, to edit it.
     */
    public function setAppointmentType(AppointmentType $appointmentType): void
    {
        $this->editingId = $appointmentType->id;
        $this->name = $appointmentType->name;
        $this->requiresRecord = $appointmentType->requires_record;
        $this->dailyLimit = (string) $appointmentType->daily_limit;
        $this->weekdays = array_values($appointmentType->weekdays?->map(fn (Weekday $weekday): string => (string) $weekday->value)->all() ?? []);

        $this->exclusiveDay = $appointmentType->exclusive_day;
        $this->schedule = match (true) {
            $appointmentType->uses_calendar => AppointmentTypeSchedule::Calendar->value,
            $appointmentType->hasWeekdays() => AppointmentTypeSchedule::Weekdays->value,
            default => AppointmentTypeSchedule::AnyDay->value,
        };

        $this->weekdayTimes = array_replace($this->weekdayTimes, $appointmentType->weekday_times ?? []);
    }

    /**
     * Validate the form for the given team and map it to the attribute shape expected by the create/update actions.
     *
     * Only what the chosen schedule uses is kept: times go with the chosen weekdays, or with any of them for a calendar.
     *
     * @return array{name: string, requires_record: bool, daily_limit: ?int, weekdays: ?list<int>, weekday_times: ?array<int, string>, uses_calendar: bool, exclusive_day: bool}
     */
    public function validatedAttributes(Team $team, ?AppointmentType $ignore = null): array
    {
        $this->name = trim($this->name);

        $validated = $this->validate([
            'name' => AppointmentTypeRules::name($team, $ignore),
            'requiresRecord' => AppointmentTypeRules::requiresRecord(),
            'dailyLimit' => AppointmentTypeRules::dailyLimit(),
            'schedule' => AppointmentTypeRules::schedule($ignore),
            'exclusiveDay' => AppointmentTypeRules::exclusiveDay(),
            ...AppointmentTypeRules::weekdays(),
        ]);

        $schedule = AppointmentTypeSchedule::from($validated['schedule']);

        $weekdays = $schedule === AppointmentTypeSchedule::Weekdays ? array_map('intval', $validated['weekdays'] ?? []) : [];
        sort($weekdays);

        $weekdayTimes = array_filter($validated['weekdayTimes'] ?? [], 'filled');

        if ($schedule !== AppointmentTypeSchedule::Calendar) {
            $weekdayTimes = array_intersect_key($weekdayTimes, array_flip($weekdays));
        }

        return [
            'name' => $validated['name'],
            'requires_record' => $validated['requiresRecord'],
            'daily_limit' => (int) $validated['dailyLimit'] ?: null,
            'weekdays' => $weekdays ?: null,
            'weekday_times' => $weekdayTimes ?: null,
            'uses_calendar' => $schedule === AppointmentTypeSchedule::Calendar,
            'exclusive_day' => $schedule === AppointmentTypeSchedule::Calendar && $validated['exclusiveDay'],
        ];
    }
}
