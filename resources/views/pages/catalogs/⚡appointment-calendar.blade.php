<?php

use App\Actions\AppointmentTypes\RemoveAppointmentTypeCalendar;
use App\Actions\AppointmentTypes\SyncReservedDates;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\AppointmentTypeDate;
use App\Models\Team;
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
     * The upcoming dates being marked in the flyout, as "Y-m-d", with the id of the type each is reserved for.
     *
     * @var array<string, string>
     */
    public array $dates = [];

    #[Locked]
    public ?int $removingId = null;

    public string $removingName = '';

    public function mount(): void
    {
        Gate::authorize('manage', [AppointmentType::class, $this->team()]);
    }

    /**
     * Open the flyout with the dates as they are saved, whatever was marked before and not saved.
     */
    public function editDates(): void
    {
        $this->dates = $this->upcomingDates
            ->mapWithKeys(fn (AppointmentTypeDate $reserved): array => [$reserved->date->toDateString() => (string) $reserved->appointment_type_id])
            ->all();
        $this->resetValidation();

        Flux::modal('reserved-dates')->show();
    }

    public function saveDates(SyncReservedDates $syncReservedDates): void
    {
        $team = $this->team();

        Gate::authorize('manage', [AppointmentType::class, $team]);

        $rows = Arr::map($this->dates, fn (mixed $typeId, string $date): array => ['date' => $date, 'appointment_type_id' => $typeId]);

        if (Validator::make(['dates' => array_values($rows)], AppointmentTypeDateRules::all($team))->fails()) {
            $this->addError('dates', __('Some dates can no longer be reserved. Close this panel and try again.'));

            return;
        }

        $newDates = $syncReservedDates->handle($team, array_map(intval(...), $this->dates));

        unset($this->upcomingDates, $this->typesWithCalendar, $this->conflicts);

        $conflicts = array_sum(Arr::only($this->conflicts, $newDates));

        Flux::modal('reserved-dates')->close();

        if ($conflicts > 0) {
            Flux::toast(
                variant: 'warning',
                duration: 10000,
                text: trans_choice('Calendar saved. 1 appointment of another type was kept on the new dates. Reschedule it if needed.|Calendar saved. :count appointments of other types were kept on the new dates. Reschedule them if needed.', $conflicts),
            );

            return;
        }

        Flux::toast(variant: 'success', text: __('Calendar saved.'));
    }

    public function confirmRemoveCalendar(int $appointmentTypeId): void
    {
        $appointmentType = $this->findAppointmentType($appointmentTypeId);

        Gate::authorize('update', $appointmentType);

        $this->removingId = $appointmentType->id;
        $this->removingName = $appointmentType->name;

        Flux::modal('remove-calendar')->show();
    }

    public function removeCalendar(RemoveAppointmentTypeCalendar $removeAppointmentTypeCalendar): void
    {
        $appointmentType = $this->findAppointmentType($this->removingId);

        Gate::authorize('update', $appointmentType);

        $removeAppointmentTypeCalendar->handle($appointmentType);

        unset($this->upcomingDates, $this->typesWithCalendar, $this->conflicts);
        $this->reset('removingId', 'removingName');

        Flux::modal('remove-calendar')->close();

        Flux::toast(variant: 'success', text: __('Calendar removed.'));
    }

    /**
     * @return Collection<int, AppointmentType>
     */
    #[Computed]
    public function appointmentTypes(): Collection
    {
        return $this->team()->appointmentTypes()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Get the types that have any reserved date, even only past ones, as they can only be scheduled on their dates.
     *
     * @return Collection<int, AppointmentType>
     */
    #[Computed]
    public function typesWithCalendar(): Collection
    {
        return $this->team()->appointmentTypes()->has('dates')->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return Collection<int, AppointmentTypeDate>
     */
    #[Computed]
    public function upcomingDates(): Collection
    {
        return $this->team()->appointmentTypeDates()
            ->with('appointmentType:id,name')
            ->where('date', '>=', today()->toDateString())
            ->orderBy('date')
            ->get();
    }

    /**
     * Get how many appointments of other types each upcoming date still has, scheduled before it was reserved.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function conflicts(): array
    {
        $typeIdsByDate = $this->upcomingDates
            ->mapWithKeys(fn (AppointmentTypeDate $reserved): array => [$reserved->date->toDateString() => $reserved->appointment_type_id]);

        return $this->team()->appointments()
            ->where('scheduled_on', '>=', today()->toDateString())
            ->takingPlace()
            ->get(['id', 'scheduled_on', 'appointment_type_id'])
            ->filter(fn (Appointment $appointment): bool => $typeIdsByDate->has($appointment->scheduled_on->toDateString())
                && $typeIdsByDate[$appointment->scheduled_on->toDateString()] !== $appointment->appointment_type_id)
            ->countBy(fn (Appointment $appointment): string => $appointment->scheduled_on->toDateString())
            ->all();
    }

    /**
     * Get the upcoming dates grouped under the name of their month.
     *
     * @return SupportCollection<string, Collection<int, AppointmentTypeDate>>
     */
    public function months(): SupportCollection
    {
        return $this->upcomingDates->groupBy(fn (AppointmentTypeDate $reserved): string => Str::ucfirst($reserved->date->translatedFormat('F Y')));
    }

    /**
     * Find one of the current team's appointment types, with the team already set for the policy checks.
     */
    private function findAppointmentType(?int $appointmentTypeId): AppointmentType
    {
        $team = $this->team();

        return $team->appointmentTypes()->findOrFail($appointmentTypeId)->setRelation('team', $team);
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

    <x-pages::team-settings.layout :heading="__('Appointment calendar')" :subheading="__('Dates reserved for a single appointment type. No other type can be scheduled on them.')">
        @if ($this->appointmentTypes->isNotEmpty())
            <x-slot:actions>
                <flux:button variant="primary" icon="calendar-days" icon:variant="outline" class="shrink-0" wire:click="editDates" data-test="reserved-dates-edit-button">
                    {{ __('Set dates') }}
                </flux:button>
            </x-slot:actions>
        @endif

        <div class="space-y-6">
            @if ($this->typesWithCalendar->isNotEmpty())
                <flux:card class="[--flux-card-padding:1rem]">
                    <flux:heading class="mb-2">{{ __('Types with a calendar') }}</flux:heading>

                    <div class="divide-y divide-zinc-100 dark:divide-white/10">
                        @foreach ($this->typesWithCalendar as $appointmentType)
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

                                <flux:dropdown position="bottom" align="end">
                                    <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" icon:variant="outline" :aria-label="__('More actions')" data-test="calendar-type-actions-trigger" />
                                    <flux:menu>
                                        <flux:menu.item variant="danger" icon="trash" icon:variant="outline" wire:click="confirmRemoveCalendar({{ $appointmentType->id }})" data-test="calendar-remove-menu-item">
                                            {{ __('Remove calendar') }}
                                        </flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        @endforeach
                    </div>
                </flux:card>
            @endif

            @forelse ($this->months() as $month => $monthDates)
                <flux:card wire:key="month-{{ $month }}" class="[--flux-card-padding:1rem]" data-test="calendar-month">
                    <flux:heading class="mb-2">{{ $month }}</flux:heading>

                    <div class="divide-y divide-zinc-100 dark:divide-white/10">
                        @foreach ($monthDates as $reserved)
                            @php($conflicts = $this->conflicts[$reserved->date->toDateString()] ?? 0)

                            <div wire:key="reserved-{{ $reserved->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2 text-sm" data-test="calendar-date-row">
                                <span class="w-24 shrink-0 tabular-nums text-zinc-500 dark:text-zinc-400">{{ $reserved->date->format('d/m') }} · {{ App\Enums\Weekday::of($reserved->date)->shortLabel() }}</span>
                                <span class="grow text-zinc-800 dark:text-white">{{ $reserved->appointmentType->name }}</span>

                                @if ($conflicts > 0)
                                    <a href="{{ route('appointments.index', ['date' => $reserved->date->toDateString()]) }}" wire:navigate data-test="calendar-date-conflicts">
                                        <flux:badge size="sm" color="amber">{{ trans_choice('1 appointment of another type|:count appointments of other types', $conflicts) }}</flux:badge>
                                    </a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </flux:card>
            @empty
                <flux:card class="[--flux-card-padding:1rem]">
                    <flux:text class="py-4 text-center text-zinc-500 dark:text-zinc-400">
                        {{ $this->appointmentTypes->isEmpty() ? __('Register an appointment type before reserving dates.') : __('No dates are reserved yet.') }}
                    </flux:text>
                </flux:card>
            @endforelse
        </div>
    </x-pages::team-settings.layout>

    <flux:modal name="reserved-dates" flyout variant="floating" class="md:w-lg">
        <form wire:submit="saveDates" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Set dates') }}</flux:heading>
                <flux:subheading>{{ __('Choose a type and click its days. Types with a calendar can only be scheduled on their dates.') }}</flux:subheading>
            </div>

            <x-appointment-types.reserved-dates wire:model="dates" :appointment-types="$this->appointmentTypes" />

            <flux:error name="dates" />

            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" wire:loading.attr="disabled" data-test="reserved-dates-save-button">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="remove-calendar" focusable class="max-w-lg">
        <form wire:submit="removeCalendar" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Remove calendar') }}</flux:heading>
                <flux:subheading>
                    {{ __('Are you sure you want to remove the calendar of :name? All its dates will be released, and it can be scheduled on other days again.', ['name' => $removingName]) }}
                </flux:subheading>
            </div>
            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" type="submit" wire:loading.attr="disabled" data-test="calendar-remove-confirm">
                    {{ __('Remove calendar') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</section>
