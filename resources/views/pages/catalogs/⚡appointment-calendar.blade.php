<?php

use App\Actions\AppointmentTypes\UpdateCalendarDates;
use App\Models\Team;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\AppointmentTypeDate;
use App\Rules\AppointmentTypeDateRules;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    /**
     * The upcoming dates being set in the flyout, as "Y-m-d", with the ids of the types that take place on each.
     *
     * @var array<string, list<string>>
     */
    public array $dates = [];

    /**
     * The dates as they were when the flyout opened, so only what was changed in it is saved.
     *
     * @var array<string, list<string>>
     */
    #[Locked]
    public array $openedDates = [];

    public function mount(): void
    {
        Gate::authorize('manage', [AppointmentType::class, $this->team()]);
    }

    /**
     * Open the flyout with the dates as they are saved, whatever was marked before and not saved.
     */
    public function editDates(): void
    {
        $this->dates = $this->openedDates = $this->savedDates();
        $this->resetValidation();

        Flux::modal('calendar-dates')->show();
    }

    public function saveDates(UpdateCalendarDates $updateCalendarDates): void
    {
        $team = $this->team();

        Gate::authorize('manage', [AppointmentType::class, $team]);

        $opened = $this->rowsOf($this->openedDates);
        $chosen = $this->rowsOf($this->dates);

        $added = $chosen->diffKeys($opened);
        $removed = $opened->diffKeys($chosen);
        $result = $this->rowsOf($this->savedDates())->diffKeys($removed)->union($added);

        if (Validator::make(['dates' => $result->values()->all()], AppointmentTypeDateRules::all($team))->fails()) {
            $this->addError('dates', __('Some dates can no longer be set. Close this panel and try again.'));

            return;
        }

        $newDates = $updateCalendarDates->handle($team, $added->values()->all(), $removed->values()->all());
        unset($this->upcomingDates);

        $conflicts = array_sum(Arr::only($this->conflicts, $newDates));

        Flux::modal('calendar-dates')->close();

        if ($conflicts > 0) {
            Flux::toast(
                variant: 'warning',
                duration: 10000,
                text: trans_choice('Calendar saved. 1 appointment with a record was kept on the new exclusive days. Reschedule it if needed.|Calendar saved. :count appointments with a record were kept on the new exclusive days. Reschedule them if needed.', $conflicts),
            );

            return;
        }

        Flux::toast(variant: 'success', text: __('Calendar saved.'));
    }

    /**
     * Get the types that only take place on the dates of their calendar.
     *
     * @return Collection<int, AppointmentType>
     */
    #[Computed]
    public function calendarTypes(): Collection
    {
        return $this->team()->appointmentTypes()->usingCalendar()->orderBy('name')->get(['id', 'name', 'requires_record', 'exclusive_day']);
    }

    /**
     * @return Collection<int, AppointmentTypeDate>
     */
    #[Computed]
    public function upcomingDates(): Collection
    {
        return $this->team()->calendarDates()
            ->with('appointmentType:id,name')
            ->upcoming()
            ->orderBy('date')
            ->get();
    }

    /**
     * Get how many appointments each exclusive day still has that it would not take, scheduled before it was set.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function conflicts(): array
    {
        $team = $this->team();

        return $team->appointments()
            ->onExclusiveDayOfAnotherType($team)
            ->where('scheduled_on', '>=', today()->toDateString())
            ->takingPlace()
            ->groupBy('scheduled_on')
            ->selectRaw('scheduled_on, count(*) as conflicts')
            ->get()
            ->mapWithKeys(fn (Appointment $day): array => [$day->scheduled_on->toDateString() => (int) $day->getAttribute('conflicts')])
            ->all();
    }

    /**
     * Get the upcoming dates of every type, grouped by day under the name of their month.
     *
     * @return SupportCollection<string, SupportCollection<string, Collection<int, AppointmentTypeDate>>>
     */
    public function months(): SupportCollection
    {
        return $this->upcomingDates->groupBy([
            fn (AppointmentTypeDate $date): string => Str::ucfirst($date->date->translatedFormat('F \d\e Y')),
            fn (AppointmentTypeDate $date): string => $date->date->toDateString(),
        ]);
    }

    /**
     * Get the upcoming dates in the calendars, as "Y-m-d", with the ids of the types that take place on each.
     *
     * @return array<string, list<string>>
     */
    private function savedDates(): array
    {
        return $this->upcomingDates
            ->groupBy(fn (AppointmentTypeDate $date): string => $date->date->toDateString())
            ->map(fn (Collection $dates): array => $dates->map(fn (AppointmentTypeDate $date): string => (string) $date->appointment_type_id)->all())
            ->all();
    }

    /**
     * Get one row for each type on each date, keyed by both so sets of dates can be compared.
     *
     * @param  array<string, mixed>  $dates
     * @return SupportCollection<string, array{date: string, appointment_type_id: string}>
     */
    private function rowsOf(array $dates): SupportCollection
    {
        return collect($dates)->flatMap(fn (mixed $typeIds, string $date): array => Arr::mapWithKeys(
            Arr::flatten(Arr::wrap($typeIds)),
            fn (mixed $typeId): array => ["{$date} {$typeId}" => ['date' => $date, 'appointment_type_id' => (string) $typeId]],
        ));
    }

    private function team(): Team
    {
        return Auth::user()->currentTeam;
    }

    public function render()
    {
        return $this->view()->title(__('Appointment calendar'));
    }
}; ?>

<section class="w-full">
    @include('partials.team-settings-heading')

    <x-pages::team-settings.layout :heading="__('Appointment calendar')" :subheading="__('The dates of the types that only take place on set dates.')">
        @if ($this->calendarTypes->isNotEmpty())
            <x-slot:actions>
                <flux:button variant="primary" icon="calendar-days" icon:variant="outline" class="shrink-0" wire:click="editDates" data-test="calendar-dates-edit-button">
                    {{ __('Set dates') }}
                </flux:button>
            </x-slot:actions>
        @endif

        <div class="space-y-6">
            @if ($this->calendarTypes->isEmpty())
                <flux:card class="flex flex-col items-center gap-4 py-8 text-center">
                    <flux:text>{{ __('No type uses a calendar yet. Edit an appointment type and choose ":option" in ":field".', ['option' => __('Calendar dates'), 'field' => __('When it takes place')]) }}</flux:text>

                    <flux:button size="sm" :href="route('team-settings.appointment-types')" wire:navigate data-test="calendar-appointment-types-link">{{ __('Appointment types') }}</flux:button>
                </flux:card>
            @else
                <flux:card class="[--flux-card-padding:1rem]">
                    <flux:heading class="mb-2">{{ __('Types with a calendar') }}</flux:heading>

                    <div class="divide-y divide-zinc-100 dark:divide-white/10">
                        @foreach ($this->calendarTypes as $appointmentType)
                            @php($typeDates = $this->upcomingDates->where('appointment_type_id', $appointmentType->id))

                            <div wire:key="calendar-type-{{ $appointmentType->id }}" class="flex items-center gap-3 py-2" data-test="calendar-type-row">
                                <div class="min-w-0 grow">
                                    <div class="text-sm font-medium text-zinc-800 dark:text-white">{{ $appointmentType->name }}</div>

                                    @if ($typeDates->isEmpty())
                                        <flux:text class="text-sm text-amber-700! dark:text-amber-400!">{{ __('No upcoming dates') }}</flux:text>
                                    @else
                                        <flux:text class="text-sm">
                                            {{ trans_choice('1 upcoming date, until :date|:count upcoming dates, until :date', $typeDates->count(), ['date' => $typeDates->last()->date->format('d/m/Y')]) }}
                                        </flux:text>
                                    @endif
                                </div>

                                @if ($appointmentType->exclusive_day)
                                    <flux:badge size="sm" color="amber">{{ __('Exclusive day') }}</flux:badge>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </flux:card>

                @foreach ($this->months() as $month => $days)
                    <flux:card wire:key="month-{{ $month }}" class="[--flux-card-padding:1rem]" data-test="calendar-month">
                        <flux:heading class="mb-2">{{ $month }}</flux:heading>

                        <div class="divide-y divide-zinc-100 dark:divide-white/10">
                            @foreach ($days as $day => $dates)
                                @php($date = $dates->first()->date)

                                <div wire:key="day-{{ $day }}" class="flex flex-wrap items-start gap-x-4 gap-y-1 py-2 text-sm" data-test="calendar-date-row">
                                    <span class="w-24 shrink-0 tabular-nums text-zinc-500 dark:text-zinc-400">{{ $date->format('d/m') }} · {{ App\Enums\Weekday::of($date)->shortLabel() }}</span>

                                    <div class="grow space-y-1 text-zinc-800 dark:text-white">
                                        @foreach ($dates as $typeDate)
                                            <div wire:key="date-{{ $typeDate->id }}">{{ $typeDate->appointmentType->name }}</div>
                                        @endforeach
                                    </div>

                                    @if ($conflicts = $this->conflicts[$day] ?? 0)
                                        <a href="{{ route('appointments.index', ['date' => $day]) }}" wire:navigate data-test="calendar-date-conflicts">
                                            <flux:badge size="sm" color="amber">{{ trans_choice('1 appointment with a record on an exclusive day|:count appointments with a record on an exclusive day', $conflicts) }}</flux:badge>
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </flux:card>
                @endforeach
            @endif
        </div>
    </x-pages::team-settings.layout>

    <flux:modal name="calendar-dates" flyout variant="floating" class="md:w-lg">
        <form wire:submit="saveDates" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Set dates') }}</flux:heading>
                <flux:subheading>{{ __('Choose a type and click its days. The types can only be scheduled on their dates.') }}</flux:subheading>
            </div>

            <x-appointment-types.calendar-dates wire:model="dates" :appointment-types="$this->calendarTypes" />

            <flux:error name="dates" />

            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" wire:loading.attr="disabled" data-test="calendar-dates-save-button">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
