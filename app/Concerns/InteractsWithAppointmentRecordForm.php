<?php

namespace App\Concerns;

use App\Actions\Appointments\SaveAppointmentRecordDraft;
use App\Actions\AppointmentTypes\CreateAppointmentType;
use App\Actions\Catalogs\CreateCatalogEntry;
use App\Enums\AppointmentMode;
use App\Enums\Catalog;
use App\Livewire\Forms\AppointmentRecordForm;
use App\Models\Appointment;
use App\Models\AppointmentRecord;
use App\Models\AppointmentType;
use App\Models\FluidicRemedy;
use App\Models\Guidance;
use App\Models\Mentor;
use App\Models\PassType;
use App\Rules\AppointmentRecordRules;
use App\Rules\AppointmentTypeRules;
use App\Rules\CatalogRules;
use Carbon\CarbonInterface;
use Closure;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Json;
use Livewire\Attributes\Renderless;

/**
 * @property-read Appointment $appointment
 */
trait InteractsWithAppointmentRecordForm
{
    use ParsesFormDates;

    public AppointmentRecordForm $form;

    /**
     * When and by whom the draft restored on mount was last changed, shown until it is saved or discarded.
     *
     * @var array{time: string, name: ?string}|null
     */
    public ?array $restoredDraft = null;

    /**
     * Whether the update being applied only changes the time of a follow-up, on the same day.
     */
    protected bool $onlyFollowUpTimeChanged = false;

    /**
     * @return Collection<int, Mentor>
     */
    #[Computed]
    public function mentors(): Collection
    {
        return $this->catalogEntries(Catalog::Mentor);
    }

    /**
     * @return Collection<int, FluidicRemedy>
     */
    #[Computed]
    public function fluidicRemedies(): Collection
    {
        return $this->catalogEntries(Catalog::FluidicRemedy);
    }

    /**
     * @return Collection<int, Guidance>
     */
    #[Computed]
    public function guidances(): Collection
    {
        return $this->catalogEntries(Catalog::Guidance);
    }

    /**
     * @return Collection<int, PassType>
     */
    #[Computed]
    public function passTypes(): Collection
    {
        return $this->catalogEntries(Catalog::PassType);
    }

    /**
     * Get what the remote pass dates modal needs to suggest the dates in the browser: the appointment day, when the
     * center gives each pass type remotely (keyed by pass type id), where the sheet is printed and its labels. Like
     * the pickers' options, the pass type names are left out of the page: the modal takes them from the pickers.
     *
     * @return array{scheduledOn: string, schedules: object, printUrl: string, labels: array<string, string>}
     */
    #[Computed]
    public function remotePassDatesConfig(): array
    {
        $schedules = $this->appointment->team->passTypes()
            ->get(['id', 'remote_weekdays', 'remote_starts_at', 'remote_ends_at'])
            ->mapWithKeys(fn (PassType $passType): array => [$passType->id => [
                'weekdays' => $passType->remoteWeekdayNumbers(),
                'schedule' => $passType->remoteScheduleLabel(),
            ]])
            ->filter(fn (array $schedule): bool => $schedule['schedule'] !== null);

        return [
            'scheduledOn' => $this->appointment->scheduled_on->toDateString(),
            'schedules' => (object) $schedules->all(),
            'printUrl' => route('appointments.remote-pass-sheet', ['appointment' => $this->appointment]),
            'labels' => [
                'noDays' => __('No days set for this pass type: the dates are suggested weekly.'),
                'onePass' => __('1 pass'),
                'passes' => __(':count passes'),
                'position' => __('Pass :position'),
                'datesSet' => __(':filled of :total dates set'),
            ],
        ];
    }

    /**
     * Get the team's appointment types, offered for the follow-up appointments.
     *
     * @return Collection<int, AppointmentType>
     */
    #[Computed]
    public function appointmentTypes(): Collection
    {
        return $this->appointment->team->appointmentTypes()->withReservedDates()->orderBy('name')->get(['id', 'team_id', 'name', 'daily_limit', 'weekdays', 'weekday_times']);
    }

    /**
     * Get how many appointments of the return type the chosen return date already has, and how many places are left.
     *
     * The return this record already scheduled does not take a place. Also carries the warning shown when the return
     * type does not take place on that weekday, or the block shown when it cannot be scheduled on that date.
     *
     * @return array{count: int, limit: ?int, remaining: ?int, type: string, date: string, warning: ?string, block: array{message: string, blocks: bool}|null}|null
     */
    #[Computed]
    public function returnDayOccupancy(): ?array
    {
        $returnOn = $this->followUpDay($this->form->returnAt);
        $returnType = $this->appointmentType($this->form->returnAppointmentTypeId);

        if ($returnOn === null || $returnType === null) {
            return null;
        }

        return [
            ...$returnType->occupancyOn($returnOn, $this->appointment->record()->value('return_appointment_id')),
            'warning' => $returnType->isOfferedOn($returnOn) ? null : $returnType->notOfferedWarning(),
            'block' => $this->followUpBlock($returnType, $returnOn, fn (): bool => AppointmentRecordRules::keepsReturnSchedule($this->appointment, $returnOn, $returnType->id)),
        ];
    }

    /**
     * Get the warning shown when the infiltration removal falls on a weekday its type does not take place, or the block
     * shown when it cannot be scheduled on that date.
     *
     * The weekday only warns: the removal can still be scheduled on another one as an exception.
     *
     * @return array{warning: ?string, block: array{message: string, blocks: bool}|null}|null
     */
    #[Computed]
    public function removalDayAlert(): ?array
    {
        if (! $this->form->schedulesRemoval()) {
            return null;
        }

        $removeOn = $this->followUpDay($this->form->infiltrationRemoveAt);
        $removalType = $this->appointmentType($this->form->removalAppointmentTypeId);

        if ($removeOn === null || $removalType === null || $removalType->isOfferedOn($removeOn)) {
            return null;
        }

        return [
            'warning' => $removalType->notOfferedWarning(),
            'block' => $this->followUpBlock($removalType, $removeOn, fn (): bool => AppointmentRecordRules::keepsRemovalSchedule($this->appointment, $removeOn, $removalType->id)),
        ];
    }

    /**
     * Get why a follow-up of the given type cannot be scheduled on the day, which only warns while it keeps the schedule.
     *
     * @param  Closure(): bool  $keepsSchedule
     * @return array{message: string, blocks: bool}|null
     */
    private function followUpBlock(AppointmentType $appointmentType, CarbonInterface $day, Closure $keepsSchedule): ?array
    {
        $message = $appointmentType->blockedReasonOn($day);

        return $message === null ? null : ['message' => $message, 'blocks' => ! $keepsSchedule()];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    #[Computed]
    public function modes(): array
    {
        return AppointmentMode::options();
    }

    /**
     * Pre-fill the removal date once an infiltration site is given.
     */
    public function updatedFormInfiltrationSite(): void
    {
        $this->suggestRemovalDate();
    }

    /**
     * Bring the removal date in line with whether the removal is scheduled: the date is cleared when it is not, so a
     * mere suggestion is not recorded, and given back when it is turned on again. A date chosen meanwhile is kept, with
     * the time its type has on that day unless it already has one.
     */
    public function updatedFormScheduleRemoval(): void
    {
        if ($this->form->scheduleRemoval) {
            if ($this->form->infiltrationRemoveAt === '') {
                $this->form->infiltrationRemoveAt = $this->form->clearedRemoveAt;
            } elseif (AppointmentRecordForm::splitFollowUp($this->form->infiltrationRemoveAt)[1] === '') {
                $this->fillRemovalTime();
            }

            $this->form->clearedRemoveAt = '';
            $this->suggestRemovalDate();

            return;
        }

        $this->form->clearedRemoveAt = $this->form->infiltrationRemoveAt;
        $this->form->infiltrationRemoveAt = '';
        $this->resetValidation('form.infiltrationRemoveAt');
    }

    /**
     * Note whether a follow-up is only getting another time on the same day, which must be kept as it was chosen.
     */
    public function updatingForm(mixed $value, string $property): void
    {
        $this->onlyFollowUpTimeChanged = in_array($property, ['infiltrationRemoveAt', 'returnAt'], true)
            && is_string($value)
            && AppointmentRecordForm::splitFollowUp($value)[0] === AppointmentRecordForm::splitFollowUp($this->form->{$property})[0];
    }

    /**
     * Follow the follow-up times when a field they depend on changes, unless only a time was chosen.
     */
    public function updatedForm(mixed $value, string $property): void
    {
        if ($this->onlyFollowUpTimeChanged) {
            $this->onlyFollowUpTimeChanged = false;

            return;
        }

        if (in_array($property, ['infiltrationRemoveAt', 'removalAppointmentTypeId', 'returnAt', 'returnAppointmentTypeId'], true)) {
            $this->fillFollowUpTimes();
        }
    }

    /**
     * Suggest a date for a removal to be scheduled without one: the first day after the appointment on which the removal
     * type takes place, or three days after the appointment when the type takes place on any day, moved past the dates
     * reserved for other types.
     */
    protected function suggestRemovalDate(): void
    {
        if (! $this->form->schedulesRemoval() || $this->form->infiltrationRemoveAt !== '') {
            return;
        }

        $removalType = $this->appointmentType($this->form->removalAppointmentTypeId);

        $takesPlaceOnAnyDay = ! $removalType?->hasCalendar() && ! $removalType?->hasWeekdays();

        $removeOn = $this->nextOfferedDayFrom($this->form->removalAppointmentTypeId, $this->appointment->scheduled_on->addDays($takesPlaceOnAnyDay ? 3 : 1));

        $this->form->infiltrationRemoveAt = AppointmentRecordForm::joinFollowUp($removeOn->toDateString(), $removalType?->startTimeOn($removeOn));
    }

    /**
     * Set the return date the given number of days after the appointment, moved to the next day the return type takes place.
     */
    public function setReturnInDays(int $days): void
    {
        $returnOn = $this->nextOfferedDayFrom($this->form->returnAppointmentTypeId, $this->appointment->scheduled_on->addDays($days));
        $this->form->returnAt = AppointmentRecordForm::joinFollowUp($returnOn->toDateString(), AppointmentRecordForm::splitFollowUp($this->form->returnAt)[1]);
        $this->fillFollowUpTimes();
    }

    /**
     * Set the removal and return times to the ones their types take place at on the chosen days.
     */
    protected function fillFollowUpTimes(): void
    {
        $this->fillRemovalTime();

        $this->form->returnAt = $this->withFollowUpTime(
            value: $this->form->returnAt,
            appointmentTypeId: $this->form->returnAppointmentTypeId,
            applies: true,
        );
    }

    /**
     * Set the removal time to the one its type takes place at on the chosen day, only when it is scheduled at this center.
     */
    protected function fillRemovalTime(): void
    {
        $this->form->infiltrationRemoveAt = $this->withFollowUpTime(
            value: $this->form->infiltrationRemoveAt,
            appointmentTypeId: $this->form->removalAppointmentTypeId,
            applies: $this->form->scheduleRemoval,
        );
    }

    public function addPassPrescription(): void
    {
        $this->form->passPrescriptions[] = [
            'pass_type_id' => '',
            'quantity' => 1,
            'mode' => $this->appointment->mode->value,
            'dates' => [],
        ];
    }

    /**
     * Start a form without passes with a blank pass row, so the first pass is picked without adding a row. A row left
     * without a pass type records nothing.
     */
    protected function addBlankPassPrescriptionWhenEmpty(): void
    {
        if ($this->form->passPrescriptions === []) {
            $this->addPassPrescription();
        }
    }

    public function removePassPrescription(int $index): void
    {
        unset($this->form->passPrescriptions[$index]);

        $this->form->passPrescriptions = array_values($this->form->passPrescriptions);
        $this->resetValidation();
    }

    /**
     * Get every entry the record's pickers offer, loaded once in the background right after the page opens.
     *
     * Keyed by the pickers' cache key: each catalog's value, plus the appointment types of the follow-ups.
     *
     * @return array<string, list<array{id: string, name: string}>>
     */
    #[Json]
    public function pickerOptions(): array
    {
        Gate::authorize('view', [AppointmentRecord::class, $this->appointment]);

        $options = [];

        foreach (Catalog::cases() as $catalog) {
            $options[$catalog->value] = $this->toPickerOptions($this->catalogEntries($catalog));
        }

        $options['appointment_types'] = $this->toPickerOptions($this->appointmentTypes);

        return $options;
    }

    /**
     * Create an entry in one of the team's catalogs from a picker and select it right away.
     *
     * The index identifies the pass prescription row the new pass type is selected in.
     *
     * @return array{id: string, name: string}
     */
    public function createCatalogEntry(CreateCatalogEntry $createCatalogEntry, Catalog $catalog, string $name, ?int $index = null): array
    {
        $team = $this->appointment->team;

        Gate::authorize('update', [AppointmentRecord::class, $this->appointment]);
        Gate::authorize('create', [$catalog->modelClass(), $team]);

        $errorKey = 'new_'.$catalog->value;

        $validated = Validator::make([$errorKey => trim($name)], [$errorKey => CatalogRules::name($team, $catalog)], [], [$errorKey => __('name')])->validate();

        $entry = $createCatalogEntry->handle($team, $catalog, $validated[$errorKey]);
        $entryId = (string) $entry->getKey();

        match ($catalog) {
            Catalog::Mentor => $this->form->mentorId = $entryId,
            Catalog::FluidicRemedy => $this->form->fluidicRemedyIds[] = $entryId,
            Catalog::Guidance => $this->form->guidanceIds[] = $entryId,
            Catalog::PassType => $index !== null && isset($this->form->passPrescriptions[$index])
                ? $this->form->passPrescriptions[$index]['pass_type_id'] = $entryId
                : null,
        };

        unset($this->{$catalog->relationName()});
        $this->resetValidation($errorKey);

        Flux::toast(variant: 'success', text: $catalog->newEntryLabel());

        return ['id' => $entryId, 'name' => $entry->getAttribute('name')];
    }

    /**
     * Create an appointment type from a follow-up picker and select it right away.
     *
     * The target is the form property of the follow-up the new type is selected in.
     *
     * @return array{id: string, name: string}
     */
    public function createAppointmentType(CreateAppointmentType $createAppointmentType, string $name, string $target): array
    {
        $team = $this->appointment->team;

        abort_unless(in_array($target, ['removalAppointmentTypeId', 'returnAppointmentTypeId'], true), 404);

        Gate::authorize('update', [AppointmentRecord::class, $this->appointment]);
        Gate::authorize('create', [AppointmentType::class, $team]);

        $errorKey = 'new_'.$target;

        $validated = Validator::make([$errorKey => trim($name)], [$errorKey => AppointmentTypeRules::name($team)], [], [$errorKey => __('name')])->validate();

        $appointmentType = $createAppointmentType->handle($team, ['name' => $validated[$errorKey]]);
        $this->form->{$target} = (string) $appointmentType->id;

        unset($this->appointmentTypes);
        $this->resetValidation([$errorKey, 'form.'.$target]);

        $this->fillFollowUpTimes();

        Flux::toast(variant: 'success', text: __('Appointment type created.'));

        return ['id' => (string) $appointmentType->id, 'name' => $appointmentType->name];
    }

    /**
     * Keep the current, unsaved state of the form so it survives leaving the page.
     *
     * Nothing is validated or scheduled: that only happens when the record is really saved.
     */
    #[Renderless]
    public function saveDraft(SaveAppointmentRecordDraft $saveAppointmentRecordDraft): string
    {
        Gate::authorize('update', [AppointmentRecord::class, $this->appointment]);

        return $this->keepDraft($saveAppointmentRecordDraft);
    }

    /**
     * Save the form as the appointment's draft, once the caller has authorized it, and tell when it was saved.
     */
    protected function keepDraft(SaveAppointmentRecordDraft $saveAppointmentRecordDraft): string
    {
        $draft = $saveAppointmentRecordDraft->handle($this->appointment, Auth::user(), $this->form->all());

        return __('Draft saved at :time', ['time' => $draft->updated_at->format('H:i')]);
    }

    /**
     * Throw away the draft and go back to the saved record.
     */
    public function discardDraft(): void
    {
        Gate::authorize('update', [AppointmentRecord::class, $this->appointment]);

        $this->appointment->recordDraft()->delete();

        $this->restoredDraft = null;
        $this->resetValidation();
        $this->fillRecordForm($this->appointment->record()->first());
    }

    /**
     * Restore the appointment's draft when it is newer than the saved record, discarding it otherwise.
     */
    protected function restoreDraft(?AppointmentRecord $record): void
    {
        $draft = $this->appointment->recordDraft()->with('user')->first();

        if ($draft === null) {
            return;
        }

        if ($record !== null && $record->updated_at->greaterThanOrEqualTo($draft->updated_at)) {
            $draft->delete();

            return;
        }

        $this->form->fillFromDraft($draft->data);
        $this->addBlankPassPrescriptionWhenEmpty();

        $this->restoredDraft = [
            'time' => $draft->updated_at->format('d/m/Y H:i'),
            'name' => $draft->user?->name,
        ];
    }

    /**
     * Hydrate the form with the appointment's saved record, or with the defaults for a new one.
     */
    protected function fillRecordForm(?AppointmentRecord $record): void
    {
        $this->form->reset();
        $this->form->returnAppointmentTypeId = $this->appointment->appointmentType->trashed() ? '' : (string) $this->appointment->appointment_type_id;
        $this->form->removalAppointmentTypeId = (string) ($this->lastRemovalAppointmentTypeId() ?? '');

        if ($record !== null) {
            $this->form->fillFromRecord($record);
        }

        // A record without an infiltration never had this choice made, so it starts as a new one does.
        if ($record?->infiltration_site === null && $record?->infiltration_remove_at === null) {
            $this->form->scheduleRemoval = $this->keepsTrackOfRemovals();
        }

        $this->addBlankPassPrescriptionWhenEmpty();
    }

    /**
     * Determine whether this team keeps track of the infiltration removals, so the form starts with the choice the
     * center usually makes: it does unless none of its latest infiltrations had the removal scheduled.
     */
    protected function keepsTrackOfRemovals(): bool
    {
        $latestChoices = AppointmentRecord::query()
            ->whereRelation('appointment', 'team_id', $this->appointment->team_id)
            ->whereNotNull('infiltration_site')
            ->latest('id')
            ->limit(AppointmentRecord::UNSCHEDULED_REMOVALS_TO_TURN_OFF)
            ->pluck('schedule_infiltration_removal');

        return $latestChoices->count() < AppointmentRecord::UNSCHEDULED_REMOVALS_TO_TURN_OFF || $latestChoices->contains(true);
    }

    /**
     * Get the type of the last infiltration removal this team scheduled, so the form learns the name the center uses.
     */
    protected function lastRemovalAppointmentTypeId(): ?int
    {
        return AppointmentRecord::query()
            ->join('appointments', 'appointments.id', '=', 'appointment_records.infiltration_removal_appointment_id')
            ->join('appointment_types', 'appointment_types.id', '=', 'appointments.appointment_type_id')
            ->where('appointments.team_id', $this->appointment->team_id)
            ->whereNull('appointments.deleted_at')
            ->whereNull('appointment_types.deleted_at')
            ->latest('appointments.id')
            ->value('appointments.appointment_type_id');
    }

    /**
     * Give a follow-up held by the form the time its type has on its day, keeping the day as it is.
     *
     * A time typed by hand, one that none of the team's types has, is kept. A time that came from a type is replaced,
     * and cleared when the follow-up does not get scheduled at this center or its type has no time for that day.
     */
    private function withFollowUpTime(string $value, string $appointmentTypeId, bool $applies): string
    {
        [$dayValue, $current] = AppointmentRecordForm::splitFollowUp($value);
        $day = $this->dateFrom($dayValue);

        if ($day === null) {
            return $value;
        }

        $typedByHand = $current !== '' && ! $this->appointmentTypes
            ->flatMap(fn (AppointmentType $appointmentType): array => $appointmentType->weekday_times ?? [])
            ->contains($current);

        $time = match (true) {
            $typedByHand => $current,
            $applies => $this->appointmentType($appointmentTypeId)?->startTimeOn($day),
            default => null,
        };

        return AppointmentRecordForm::joinFollowUp($day->toDateString(), $time);
    }

    /**
     * Get the day of a follow-up held by the form, or null when it has none.
     */
    private function followUpDay(string $value): ?CarbonInterface
    {
        return $this->dateFrom(AppointmentRecordForm::splitFollowUp($value)[0]);
    }

    /**
     * Get one of the team's appointment types by the id a form field holds, or null when none is chosen.
     */
    private function appointmentType(string $appointmentTypeId): ?AppointmentType
    {
        return $this->appointmentTypes->firstWhere('id', (int) $appointmentTypeId);
    }

    /**
     * Get the first day, starting from the given one, on which the chosen follow-up type takes place.
     */
    private function nextOfferedDayFrom(string $appointmentTypeId, CarbonInterface $date): CarbonInterface
    {
        return $this->appointmentType($appointmentTypeId)?->nextOfferedDayFrom($date) ?? $date;
    }

    /**
     * Shape entries the way the catalog picker expects them.
     *
     * @param  Collection<int, Model>  $entries
     * @return list<array{id: string, name: string}>
     */
    private function toPickerOptions(Collection $entries): array
    {
        return $entries->map(fn (Model $entry): array => [
            'id' => (string) $entry->getKey(),
            'name' => $entry->getAttribute('name'),
        ])->values()->all();
    }

    /**
     * @return Collection<int, Model>
     */
    private function catalogEntries(Catalog $catalog): Collection
    {
        return $this->appointment->team->{$catalog->relationName()}()->orderBy('name')->get(['id', 'name']);
    }
}
