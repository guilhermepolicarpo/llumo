<?php

namespace App\Models;

use App\Concerns\GeneratesUniqueTeamSlugs;
use App\Concerns\HasFormattedAddress;
use App\Concerns\HasFormattedPhone;
use App\Enums\AttendanceSheetSection;
use App\Enums\BrazilianState;
use App\Enums\TeamRole;
use Database\Factories\TeamFactory;
use finfo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string|null $legal_name
 * @property string $slug
 * @property string|null $logo_path
 * @property string|null $phone
 * @property string|null $postal_code
 * @property string|null $street
 * @property string|null $number
 * @property string|null $complement
 * @property string|null $district
 * @property string|null $city
 * @property BrazilianState|null $state
 * @property int $loan_period_days
 * @property int|null $loan_max_renewals
 * @property int|null $loan_max_active_per_person
 * @property SupportCollection<int, AttendanceSheetSection>|null $attendance_sheet_hidden_sections
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string|null $logo_url
 * @property-read Membership|null $pivot The user's membership, when the team was loaded through a user's teams.
 * @property-read string $display_legal_name
 * @property-read string|null $formatted_phone
 * @property-read string|null $formatted_address
 * @property-read Collection<int, TeamInvitation> $invitations
 * @property-read Collection<int, Membership> $memberships
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, AssistedPerson> $assistedPeople
 * @property-read Collection<int, AppointmentType> $appointmentTypes
 * @property-read Collection<int, AppointmentTypeDate> $calendarDates
 * @property-read Collection<int, AppointmentType> $exclusiveAppointmentTypes
 * @property-read Collection<int, Appointment> $appointments
 * @property-read Collection<int, Mentor> $mentors
 * @property-read Collection<int, FluidicRemedy> $fluidicRemedies
 * @property-read Collection<int, Guidance> $guidances
 * @property-read Collection<int, PassType> $passTypes
 * @property-read Collection<int, Author> $authors
 * @property-read Collection<int, Publisher> $publishers
 * @property-read Collection<int, BookCategory> $bookCategories
 * @property-read Collection<int, BookCollection> $bookCollections
 * @property-read Collection<int, Book> $books
 * @property-read Collection<int, BookCopy> $bookCopies
 * @property-read Collection<int, BookLoan> $bookLoans
 */
#[Fillable([
    'name',
    'legal_name',
    'slug',
    'logo_path',
    'phone',
    'postal_code',
    'street',
    'number',
    'complement',
    'district',
    'city',
    'state',
    'loan_period_days',
    'loan_max_renewals',
    'loan_max_active_per_person',
    'attendance_sheet_hidden_sections',
])]
#[RouteKey('slug')]
class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use GeneratesUniqueTeamSlugs, HasFactory, HasFormattedAddress, HasFormattedPhone, SoftDeletes;

    /**
     * How many days a book is lent for when the team has not chosen otherwise.
     */
    public const int DEFAULT_LOAN_PERIOD_DAYS = 14;

    /**
     * The model's default values for attributes, matching the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'loan_period_days' => self::DEFAULT_LOAN_PERIOD_DAYS,
    ];

    /**
     * Bootstrap the model and its traits.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Team $team) {
            if (empty($team->slug)) {
                $team->slug = static::generateUniqueTeamSlug($team->name);
            }
        });

        static::updating(function (Team $team) {
            if ($team->isDirty('name')) {
                $team->slug = static::generateUniqueTeamSlug($team->name, $team->id);
            }
        });
    }

    /**
     * Get the team owner.
     */
    public function owner(): ?Model
    {
        return $this->members()
            ->wherePivot('role', TeamRole::Owner->value)
            ->first();
    }

    /**
     * Get all members of this team.
     *
     * @return BelongsToMany<User, $this, Membership, 'pivot'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_members', 'team_id', 'user_id')
            ->using(Membership::class)
            ->withPivot(['role'])
            ->withTimestamps();
    }

    /**
     * Get all memberships for this team.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Get all invitations for this team.
     *
     * @return HasMany<TeamInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(TeamInvitation::class);
    }

    /**
     * Get all assisted people belonging to this team.
     *
     * @return HasMany<AssistedPerson, $this>
     */
    public function assistedPeople(): HasMany
    {
        return $this->hasMany(AssistedPerson::class);
    }

    /**
     * Get all appointment types belonging to this team.
     *
     * @return HasMany<AppointmentType, $this>
     */
    public function appointmentTypes(): HasMany
    {
        return $this->hasMany(AppointmentType::class);
    }

    /**
     * Get the dates in the calendars of this team's appointment types, apart from the types that stopped using one.
     *
     * @return HasManyThrough<AppointmentTypeDate, AppointmentType, $this>
     */
    public function calendarDates(): HasManyThrough
    {
        return $this->hasManyThrough(AppointmentTypeDate::class, AppointmentType::class)->where('uses_calendar', true);
    }

    /**
     * Get the appointment types whose calendar dates take no other type with a record.
     *
     * @return HasMany<AppointmentType, $this>
     */
    public function exclusiveAppointmentTypes(): HasMany
    {
        return $this->appointmentTypes()->usingCalendar()->where('exclusive_day', true);
    }

    /**
     * Get all appointments belonging to this team.
     *
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Get all mentors belonging to this team.
     *
     * @return HasMany<Mentor, $this>
     */
    public function mentors(): HasMany
    {
        return $this->hasMany(Mentor::class);
    }

    /**
     * Get all fluidic remedies belonging to this team.
     *
     * @return HasMany<FluidicRemedy, $this>
     */
    public function fluidicRemedies(): HasMany
    {
        return $this->hasMany(FluidicRemedy::class);
    }

    /**
     * Get all guidances belonging to this team.
     *
     * @return HasMany<Guidance, $this>
     */
    public function guidances(): HasMany
    {
        return $this->hasMany(Guidance::class);
    }

    /**
     * Get all pass types belonging to this team.
     *
     * @return HasMany<PassType, $this>
     */
    public function passTypes(): HasMany
    {
        return $this->hasMany(PassType::class);
    }

    /**
     * Get all authors belonging to this team.
     *
     * @return HasMany<Author, $this>
     */
    public function authors(): HasMany
    {
        return $this->hasMany(Author::class);
    }

    /**
     * Get all publishers belonging to this team.
     *
     * @return HasMany<Publisher, $this>
     */
    public function publishers(): HasMany
    {
        return $this->hasMany(Publisher::class);
    }

    /**
     * Get all book categories belonging to this team.
     *
     * @return HasMany<BookCategory, $this>
     */
    public function bookCategories(): HasMany
    {
        return $this->hasMany(BookCategory::class);
    }

    /**
     * Get all book collections belonging to this team.
     *
     * @return HasMany<BookCollection, $this>
     */
    public function bookCollections(): HasMany
    {
        return $this->hasMany(BookCollection::class);
    }

    /**
     * Get all books in the library belonging to this team.
     *
     * @return HasMany<Book, $this>
     */
    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    /**
     * Get all book copies belonging to this team.
     *
     * @return HasMany<BookCopy, $this>
     */
    public function bookCopies(): HasMany
    {
        return $this->hasMany(BookCopy::class);
    }

    /**
     * Get all book loans belonging to this team.
     *
     * @return HasMany<BookLoan, $this>
     */
    public function bookLoans(): HasMany
    {
        return $this->hasMany(BookLoan::class);
    }

    /**
     * Determine whether the blank attendance sheet prints the given section. A team that never chose prints them all.
     */
    public function printsOnAttendanceSheet(AttendanceSheetSection $section): bool
    {
        return ! $this->attendance_sheet_hidden_sections?->contains($section);
    }

    /**
     * Get the team's logo embedded as a data URI, so a PDF renderer never has to reach the disk or the network for it.
     */
    public function logoDataUri(): ?string
    {
        $contents = $this->logo_path ? Storage::disk('public')->get($this->logo_path) : null;

        if ($contents === null) {
            return null;
        }

        return 'data:'.(new finfo(FILEINFO_MIME_TYPE))->buffer($contents).';base64,'.base64_encode($contents);
    }

    /**
     * Get the publicly accessible URL for the team's logo.
     *
     * @return Attribute<string|null, never>
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::make(get: fn (): ?string => $this->logo_path
            ? Storage::disk('public')->url($this->logo_path)
            : null);
    }

    /**
     * Get the team's full legal name, falling back to its short name when none was given.
     *
     * @return Attribute<string, never>
     */
    protected function displayLegalName(): Attribute
    {
        return Attribute::make(get: fn (): string => $this->legal_name ?: $this->name);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => BrazilianState::class,
            'loan_period_days' => 'integer',
            'loan_max_renewals' => 'integer',
            'loan_max_active_per_person' => 'integer',
            'attendance_sheet_hidden_sections' => AsEnumCollection::of(AttendanceSheetSection::class),
        ];
    }
}
