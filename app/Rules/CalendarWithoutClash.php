<?php

namespace App\Rules;

use App\Enums\AppointmentTypeSchedule;
use App\Models\AppointmentType;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class CalendarWithoutClash implements DataAwareRule, ValidationRule
{
    /**
     * The data under validation, which holds whether the type requires a record and has the day to itself.
     *
     * @var array<string, mixed>
     */
    protected array $data = [];

    public function __construct(protected AppointmentType $appointmentType) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Fail when the type, as it is about to be saved, can no longer share one of its upcoming dates with another type.
     *
     * Dates kept from a calendar the type stopped using are not shown to anyone, so they never fail: the ones that clash
     * are dropped when the type goes back to its calendar.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== AppointmentTypeSchedule::Calendar->value || ! $this->appointmentType->uses_calendar) {
            return;
        }

        $clash = (clone $this->appointmentType)
            ->fill([
                'requires_record' => (bool) ($this->data['requiresRecord'] ?? false),
                'exclusive_day' => (bool) ($this->data['exclusiveDay'] ?? false),
            ])
            ->firstCalendarClash();

        if ($clash !== null) {
            $fail(__(':type also takes place on :date, and an exclusive day takes no other type with a record. Change the calendar first.', [
                'type' => $clash->appointmentType->name,
                'date' => $clash->date->format('d/m/Y'),
            ]));
        }
    }
}
