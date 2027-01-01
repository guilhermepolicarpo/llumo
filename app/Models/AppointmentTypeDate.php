<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AppointmentTypeDateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A date the center reserves for a single appointment type: no other type can be scheduled on it, and the type itself
 * can only be scheduled on its dates.
 *
 * @property int $id
 * @property int $team_id
 * @property int $appointment_type_id
 * @property CarbonImmutable $date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read AppointmentType $appointmentType
 */
#[Fillable([
    'team_id',
    'appointment_type_id',
    'date',
])]
class AppointmentTypeDate extends Model
{
    /** @use HasFactory<AppointmentTypeDateFactory> */
    use HasFactory;

    /**
     * Get the team this date belongs to.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Get the appointment type the date is reserved for.
     *
     * @return BelongsTo<AppointmentType, $this>
     */
    public function appointmentType(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class);
    }

    /**
     * Scope the query to the dates from today on.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->where('date', '>=', today()->toDateString());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
