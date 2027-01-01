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
 * A date in the calendar of an appointment type, which can only be scheduled on its dates.
 *
 * @property int $id
 * @property int $appointment_type_id
 * @property CarbonImmutable $date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AppointmentType $appointmentType
 */
#[Fillable([
    'appointment_type_id',
    'date',
])]
class AppointmentTypeDate extends Model
{
    /** @use HasFactory<AppointmentTypeDateFactory> */
    use HasFactory;

    /**
     * Get the appointment type the date belongs to.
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
