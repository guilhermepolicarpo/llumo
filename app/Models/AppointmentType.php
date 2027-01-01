<?php

namespace App\Models;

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
     * Get the dates reserved for this type.
     *
     * @return HasMany<AppointmentTypeDate, $this>
     */
    public function dates(): HasMany
    {
        return $this->hasMany(AppointmentTypeDate::class);
    }

    /**
     * Scope the query to load what tells on which dates the types can be scheduled, so checking many dates of many types
     * reads the team's reserved dates only once.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withReservedDates(Builder $query): void
    {
        $query->with('team.appointmentTypeDates.appointmentType:id,name');
    }

    /**
     * Determine whether this type has a calendar: dates of its own, past or future, outside which it cannot be scheduled.
     */
    public function hasCalendar(): bool
    {
        return in_array($this->id, $this->reservations(), true);
    }

    /**
     * Get why an appointment of this type cannot be scheduled on the given date, or null when it can.
     *
     * A type with a calendar only takes its own dates, and no other type takes them.
     */
    public function blockedReasonOn(CarbonInterface $date): ?string
    {
        $reservedForId = $this->reservations()[$date->toDateString()] ?? null;

        if ($reservedForId === $this->id) {
            return null;
        }

        if ($this->hasCalendar() && $this->upcomingDates(1) === []) {
            return __(':type can only be scheduled on the dates of its calendar, which has no upcoming dates.', ['type' => $this->name]);
        }

        if ($this->hasCalendar()) {
            return __(':type can only be scheduled on the dates of its calendar.', ['type' => $this->name]);
        }

        if ($reservedForId === null) {
            return null;
        }

        $reservedFor = $this->team->appointmentTypeDates->firstWhere('appointment_type_id', $reservedForId)->appointmentType;

        return __('This date is reserved for :type.', ['type' => $reservedFor->name]);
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
     * Determine whether appointments of this type only take place on some weekdays.
     */
    public function hasWeekdays(): bool
    {
        return filled($this->weekdays);
    }

    /**
     * Determine whether appointments of this type take place on the given date.
     *
     * The calendar of a type prevails over its weekdays. Without one, the type takes place on its weekdays, or on any day
     * when it has none, except on the dates reserved for other types.
     */
    public function isOfferedOn(CarbonInterface $date): bool
    {
        if ($this->blockedReasonOn($date) !== null) {
            return false;
        }

        return $this->hasCalendar() || ! $this->hasWeekdays() || $this->weekdays->contains(Weekday::of($date));
    }

    /**
     * Get the first date, starting from the given one, on which appointments of this type take place, or the given one
     * when there is none within a year.
     */
    public function nextOfferedDayFrom(CarbonInterface $date): CarbonInterface
    {
        if ($this->hasCalendar()) {
            $next = $this->calendarDatesFrom($date)[0] ?? null;

            return $next === null ? $date : Date::parse($next);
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
     * "Mon 19:15, Wed", or "Any day".
     */
    public function weekdaysShortLabel(): string
    {
        return $this->hasWeekdays()
            ? $this->sortedWeekdays()->map(fn (Weekday $weekday): string => trim($weekday->shortLabel().' '.($this->weekday_times[$weekday->value] ?? '')))->implode(', ')
            : __('Any day');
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
     * Get the dates of this type's calendar from the given day on, in order, as "Y-m-d".
     *
     * @return list<string>
     */
    private function calendarDatesFrom(CarbonInterface $day): array
    {
        $dates = array_filter(
            array_keys($this->reservations(), $this->id, true),
            fn (string $date): bool => $date >= $day->toDateString(),
        );
        sort($dates);

        return $dates;
    }

    /**
     * Get the id of the type each of the team's reserved dates belongs to, keyed by "Y-m-d".
     *
     * @return array<string, int>
     */
    private function reservations(): array
    {
        return once(fn (): array => $this->team->appointmentTypeDates
            ->mapWithKeys(fn (AppointmentTypeDate $reserved): array => [$reserved->date->toDateString() => $reserved->appointment_type_id])
            ->all());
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
        ];
    }
}
