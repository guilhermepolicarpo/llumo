<?php

namespace App\Rules;

use App\Concerns\ParsesFormDates;
use App\Models\Team;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Translation\PotentiallyTranslatedString;

class AppointmentDateAvailable implements DataAwareRule, ValidationRule
{
    use ParsesFormDates;

    /**
     * The data under validation, which holds the chosen appointment type.
     *
     * @var array<string, mixed>
     */
    protected array $data = [];

    /**
     * @param  string  $typeField  the field holding the chosen appointment type
     * @param  Closure(CarbonInterface, int): bool  $keepsSchedule  whether the day and type schedule nothing new
     */
    public function __construct(protected Team $team, protected string $typeField, protected Closure $keepsSchedule)
    {
        //
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Fail when the date, with or without a time, is outside the calendar of the chosen type, or is an exclusive day it cannot share.
     *
     * An appointment scheduled before its date became unavailable may stay there. Missing or invalid values are left to the
     * rules of their own fields.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $appointmentTypeId = $this->data[$this->typeField] ?? null;
        $day = is_string($value) ? $this->dateFrom(Str::before($value, ' ')) : null;

        if (! is_numeric($appointmentTypeId) || $day === null) {
            return;
        }

        $reason = $this->team->appointmentTypes()
            ->withExclusiveDays()
            ->find((int) $appointmentTypeId)
            ?->blockedReasonOn($day);

        if ($reason !== null && ! ($this->keepsSchedule)($day, (int) $appointmentTypeId)) {
            $fail($reason);
        }
    }
}
