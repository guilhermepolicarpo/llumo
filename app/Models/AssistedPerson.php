<?php

namespace App\Models;

use App\Concerns\HasFormattedAddress;
use App\Concerns\HasFormattedPhone;
use App\Enums\AppointmentStatus;
use App\Enums\BrazilianState;
use Carbon\CarbonInterface;
use Database\Factories\AssistedPersonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property Carbon|null $birth_date
 * @property string|null $phone
 * @property string|null $email
 * @property bool $receives_notifications
 * @property string|null $postal_code
 * @property string|null $street
 * @property string|null $number
 * @property string|null $complement
 * @property string|null $district
 * @property string|null $city
 * @property BrazilianState|null $state
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string|null $formatted_address
 * @property-read string|null $address_line
 * @property-read string|null $address_city_line
 * @property-read string|null $address_summary
 * @property-read int|null $age
 * @property-read string|null $formatted_age
 * @property-read string|null $formatted_phone
 * @property-read string|null $contact
 * @property-read Team $team
 * @property-read Collection<int, Appointment> $appointments
 * @property-read Collection<int, AppointmentRecord> $appointmentRecords
 * @property-read Collection<int, BookLoan> $bookLoans
 */
#[Fillable([
    'team_id',
    'name',
    'birth_date',
    'phone',
    'email',
    'receives_notifications',
    'postal_code',
    'street',
    'number',
    'complement',
    'district',
    'city',
    'state',
])]
class AssistedPerson extends Model
{
    /** @use HasFactory<AssistedPersonFactory> */
    use HasFactory, HasFormattedAddress, HasFormattedPhone, Notifiable, SoftDeletes;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'receives_notifications' => true,
    ];

    /**
     * Get the team this assisted person belongs to.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Get the appointments scheduled for this assisted person.
     *
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Get the books lent to this assisted person.
     *
     * @return HasMany<BookLoan, $this>
     */
    public function bookLoans(): HasMany
    {
        return $this->hasMany(BookLoan::class);
    }

    /**
     * Get the date of this assisted person's last completed appointment before the given date.
     */
    public function lastVisitBefore(CarbonInterface $date): ?Carbon
    {
        $lastVisitOn = $this->appointments()
            ->where('status', AppointmentStatus::Completed)
            ->where('scheduled_on', '<', $date->toDateString())
            ->max('scheduled_on');

        return $lastVisitOn ? Carbon::parse($lastVisitOn) : null;
    }

    /**
     * Get the records filled during this assisted person's appointments.
     *
     * @return HasManyThrough<AppointmentRecord, Appointment, $this>
     */
    public function appointmentRecords(): HasManyThrough
    {
        return $this->hasManyThrough(AppointmentRecord::class, Appointment::class);
    }

    /**
     * Get the records of this assisted person's completed appointments, latest first.
     *
     * @return HasManyThrough<AppointmentRecord, Appointment, $this>
     */
    public function completedAppointmentRecords(): HasManyThrough
    {
        return $this->appointmentRecords()
            ->where('appointments.status', AppointmentStatus::Completed)
            ->orderByDesc('appointments.scheduled_on')
            ->orderByDesc('appointments.id');
    }

    /**
     * Get the channels this assisted person can be notified through: only those they have contact details for,
     * and none once they have unsubscribed or were deleted.
     *
     * @return list<string>
     */
    public function notificationChannels(): array
    {
        return ! $this->trashed() && $this->receives_notifications && $this->email ? ['mail'] : [];
    }

    /**
     * Route notifications for the mail channel.
     *
     * @return array<string, string>
     */
    public function routeNotificationForMail(Notification $notification): array
    {
        return [$this->email => $this->name];
    }

    /**
     * Get the signed link with which this assisted person stops receiving notifications. It never expires, so the
     * link in an old message keeps working.
     */
    public function notificationsUnsubscribeUrl(): string
    {
        return URL::signedRoute('notifications.unsubscribe', ['assistedPerson' => $this]);
    }

    /**
     * Get the assisted person's age in years, based on their birth date.
     *
     * @return Attribute<int|null, never>
     */
    protected function age(): Attribute
    {
        return Attribute::make(get: fn (): ?int => $this->birth_date === null ? null : (int) $this->birth_date->diffInYears(today()));
    }

    /**
     * Get the assisted person's age as a display string in years, or months if under a year old.
     *
     * @return Attribute<string|null, never>
     */
    protected function formattedAge(): Attribute
    {
        return Attribute::make(get: function (): ?string {
            if (! $this->birth_date) {
                return null;
            }

            $years = (int) $this->birth_date->diffInYears(today());

            if ($years >= 1) {
                return trans_choice(':count year|:count years', $years);
            }

            $months = (int) $this->birth_date->diffInMonths(today());

            return trans_choice(':count month|:count months', $months);
        });
    }

    /**
     * Get the assisted person's formatted phone, or their email as a fallback.
     *
     * @return Attribute<string|null, never>
     */
    protected function contact(): Attribute
    {
        return Attribute::make(get: fn (): ?string => $this->formatted_phone ?? $this->email);
    }

    /**
     * Scope the query to people whose name contains every word of the search term, in any order.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function matchingName(Builder $query, string $search): void
    {
        foreach (preg_split('/\s+/', trim($search)) as $word) {
            $query->whereLike('name', "%{$word}%");
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'receives_notifications' => 'boolean',
            'state' => BrazilianState::class,
        ];
    }
}
