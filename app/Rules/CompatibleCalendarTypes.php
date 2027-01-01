<?php

namespace App\Rules;

use App\Models\AppointmentType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Translation\PotentiallyTranslatedString;

class CompatibleCalendarTypes implements ValidationRule
{
    /**
     * @param  Collection<int, AppointmentType>  $calendarTypes
     */
    public function __construct(private Collection $calendarTypes) {}

    /**
     * Fail when a date is given to types that cannot share a day. Unknown types are left to the rules of their own field.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $clashes = collect(is_array($value) ? $value : [])
            ->groupBy('date')
            ->map(fn ($dates) => $this->calendarTypes->only($dates->pluck('appointment_type_id')->all()))
            ->contains(fn (Collection $types): bool => $types->contains(
                fn (AppointmentType $type): bool => $types->contains(fn (AppointmentType $other): bool => $type->clashesWith($other)),
            ));

        if ($clashes) {
            $fail(__('An exclusive day takes no other type with a record.'));
        }
    }
}
