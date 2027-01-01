<?php

namespace App\Models;

use App\Enums\AppointmentTypeSchedule;
use App\Enums\Weekday;
use Carbon\CarbonInterface;
use Database\Factories\AppointmentTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Date;

/**
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property bool $requires_record
 * @property int|null $daily_limit
 * @property SupportCollection<int, Weekday>|null $weekdays
 * @property array<int, string>|null $weekday_times
 * @property bool $uses_calendar
 * @property bool $exclusive_day
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Team $team
 * @property-read Collection<int, Appointment> $appointments
 * @property-read Collection<int, AppointmentTypeDate> $dates
 */
#[Fillable([
    'team_id',
    'name',
    'requires_record',
    'daily_limit',
    'weekdays',
    'weekday_times',
    'uses_calendar',
    'exclusive_day',
])]
class AppointmentType extends Model
{
    /** @use HasFactory<AppointmentTypeFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the team this appointment type belongs to.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Get the appointments of this type.
     *
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Get the dates of this type's calendar, which only count while it uses one.
     *
     * @return HasMany<AppointmentTypeDate, $this>
     */
    public function dates(): HasMany
    {
        return $this->hasMany(AppointmentTypeDate::class);
    }

    /**
     * Scope the query to the types that only take place on the dates of their calendar.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function usingCalendar(Builder $query): void
    {
        $query->where('uses_calendar', true);
    }

    /**
     * Scope the query to load the exclusive days of the team, so checking many dates of a type does not query again. The
     * dates of each type are left to load when needed, as only the chosen ones are checked.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withExclusiveDays(Builder $query): void
    {
        $query->with('team.exclusiveAppointmentTypes.dates');
    }

    /**
     * Get why an appointment of this type cannot be scheduled on the given date, or null when it can.
     *
     * A type with a calendar only takes its own dates, and a type with a record does not take the exclusive days of others.
     */
    public function blockedReasonOn(CarbonInterface $date): ?string
    {
        if ($this->isOutsideCalendarOn($date)) {
            return $this->upcomingDates(1) === []
                ? __(':type can only be scheduled on the dates of its calendar, which has no upcoming dates.', ['type' => $this->name])
                : __(':type can only be scheduled on the dates of its calendar.', ['type' => $this->name]);
        }

        $exclusiveType = $this->exclusiveTypeOn($date);

        if ($exclusiveType === null) {
            return null;
        }

        return __('This date is exclusive to :type.', ['type' => $exclusiveType->name]);
    }

    /**
     * Determine whether the two types cannot take place on the same day: one has the day to itself and the other requires
     * a record. Types without a record can always share the day.
     *
     * Appointment::onExclusiveDayOfAnotherType() is the same rule as a query.
     */
    public function clashesWith(self $other): bool
    {
        return $this->isNot($other)
            && (($this->exclusive_day && $other->requires_record) || ($other->exclusive_day && $this->requires_record));
    }

    /**
     * Get the first upcoming date of this type's calendar that is also in the calendar of a type it clashes with.
     */
    public function firstCalendarClash(): ?AppointmentTypeDate
    {
        return $this->clashingDates()
            ->with('appointmentType')
            ->whereIn('date', $this->dates()->select('date'))
            ->orderBy('date')
            ->first();
    }

    /**
     * Remove the upcoming dates of this type's calendar that are also in the calendar of a type it clashes with.
     *
     * @return int how many dates were removed
     */
    public function dropClashingDates(): int
    {
        $ids = $this->dates()->upcoming()->whereIn('date', $this->clashingDates()->select('date'))->pluck('id');

        return $this->dates()->whereKey($ids)->delete();
    }

    /**
     * Get the upcoming calendar dates of the types this one clashes with.
     *
     * @return Builder<AppointmentTypeDate>
     */
    private function clashingDates(): Builder
    {
        $clashingTypes = $this->team->appointmentTypes()->usingCalendar()->get()->filter($this->clashesWith(...));

        return AppointmentTypeDate::query()
            ->upcoming()
            ->whereIn('appointment_type_id', $clashingTypes->modelKeys());
    }

    private function isOutsideCalendarOn(CarbonInterface $date): bool
    {
        return $this->uses_calendar && ! in_array($date->toDateString(), $this->calendarDates(), true);
    }

    /**
     * Get the other type that has the given date to itself, if that keeps this one from taking place on it.
     */
    private function exclusiveTypeOn(CarbonInterface $date): ?self
    {
        return $this->team->exclusiveAppointmentTypes->first(
            fn (self $type): bool => $this->clashesWith($type) && in_array($date->toDateString(), $type->calendarDates(), true),
        );
    }

    /**
     * Get the next dates of this type's calendar, from today on, as "Y-m-d".
     *
     * @return list<string>
     */
    public function upcomingDates(int $limit): array
    {
        return array_slice($this->calendarDatesFrom(today()), 0, $limit);
    }

    /**
     * Get how the days on which appointments of this type take place are chosen.
     */
    public function schedule(): AppointmentTypeSchedule
    {
        return match (true) {
            $this->uses_calendar => AppointmentTypeSchedule::Calendar,
            $this->hasWeekdays() => AppointmentTypeSchedule::Weekdays,
            default => AppointmentTypeSchedule::AnyDay,
        };
    }

    /**
     * Determine whether appointments of this type only take place on some weekdays.
     */
    public function hasWeekdays(): bool
    {
        return filled($this->weekdays);
    }

    /**
     * Determine whether appointments of this type take place on the given date.
     *
     * The type takes place on the dates of its calendar, on its weekdays, or on any day when it has neither, except on the
     * days it cannot share with an exclusive type.
     */
    public function isOfferedOn(CarbonInterface $date): bool
    {
        return ! $this->isOutsideCalendarOn($date)
            && $this->exclusiveTypeOn($date) === null
            && (! $this->hasWeekdays() || $this->weekdays->contains(Weekday::of($date)));
    }

    /**
     * Get the first date, starting from the given one, on which appointments of this type take place, or the given one
     * when there is none within a year.
     */
    public function nextOfferedDayFrom(CarbonInterface $date): CarbonInterface
    {
        if ($this->uses_calendar) {
            $next = array_find(
                array_map(Date::parse(...), $this->calendarDatesFrom($date)),
                fn (CarbonInterface $calendarDate): bool => $this->isOfferedOn($calendarDate),
            );

            return $next ?? $date;
        }

        for ($day = 0; $day < 366; $day++) {
            if ($this->isOfferedOn($date->addDays($day))) {
                return $date->addDays($day);
            }
        }

        return $date;
    }

    /**
     * Get the time, as "H:i", at which the assisted person must be at the center for an appointment of this type on
     * the given date's weekday, or null when the center has not set one.
     */
    public function startTimeOn(CarbonInterface $date): ?string
    {
        return $this->weekday_times[Weekday::of($date)->value] ?? null;
    }

    /**
     * Get the weekdays on which appointments of this type take place, as in "Mondays and Wednesdays".
     */
    public function weekdaysLabel(): string
    {
        return Weekday::pluralList($this->weekdays ?? []);
    }

    /**
     * Get the abbreviated weekdays on which appointments of this type take place, with their times when set, as in
     * "Mon 19:15, Wed", "Calendar dates" or "Any day".
     */
    public function weekdaysShortLabel(): string
    {
        return $this->schedule() === AppointmentTypeSchedule::Weekdays
            ? $this->sortedWeekdays()->map(fn (Weekday $weekday): string => trim($weekday->shortLabel().' '.($this->weekday_times[$weekday->value] ?? '')))->implode(', ')
            : $this->schedule()->label();
    }

    /**
     * Get the warning shown when an appointment of this type falls on a day it does not take place.
     */
    public function notOfferedWarning(): string
    {
        return __(':type appointments only take place on :weekdays.', ['type' => $this->name, 'weekdays' => $this->weekdaysLabel()]);
    }

    /**
     * Get how many appointments of this type the given day already has, and how many places are left.
     *
     * Canceled appointments do not take a place, and neither does the given appointment. Filtering by team lets the
     * count use the team and date index instead of reading the type's whole history, so the type must be loaded with team_id.
     *
     * @return array{count: int, limit: ?int, remaining: ?int, type: string, date: string}
     */
    public function occupancyOn(CarbonInterface $day, ?int $exceptAppointmentId = null): array
    {
        $count = $this->appointments()
            ->where('team_id', $this->team_id)
            ->scheduledOn($day)
            ->takingPlace()
            ->when($exceptAppointmentId, fn ($query, int $id) => $query->whereKeyNot($id))
            ->count();

        return [
            'count' => $count,
            'limit' => $this->daily_limit,
            'remaining' => $this->daily_limit === null ? null : max(0, $this->daily_limit - $count),
            'type' => $this->name,
            'date' => $day->format('d/m/Y'),
        ];
    }

    /**
     * Get the dates of this type's calendar from the given day on, as "Y-m-d".
     *
     * @return list<string>
     */
    private function calendarDatesFrom(CarbonInterface $day): array
    {
        return array_values(array_filter($this->calendarDates(), fn (string $date): bool => $date >= $day->toDateString()));
    }

    /**
     * Get the dates of this type's calendar in order, as "Y-m-d", none when it does not use one.
     *
     * @return list<string>
     */
    private function calendarDates(): array
    {
        return once(fn (): array => $this->uses_calendar
            ? array_values($this->dates->map(fn (AppointmentTypeDate $date): string => $date->date->toDateString())->sort()->all())
            : []);
    }

    /**
     * @return SupportCollection<int, Weekday>
     */
    private function sortedWeekdays(): SupportCollection
    {
        return ($this->weekdays ?? collect())->sortBy(fn (Weekday $weekday): int => $weekday->value)->values();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_record' => 'boolean',
            'daily_limit' => 'integer',
            'weekdays' => AsEnumCollection::of(Weekday::class),
            'weekday_times' => 'array',
            'uses_calendar' => 'boolean',
            'exclusive_day' => 'boolean',
        ];
    }
}
