<?php

use App\Actions\Appointments\PerformAppointmentAction;
use App\Concerns\InteractsWithAppointmentActions;
use App\Concerns\InteractsWithTableSorting;
use App\Enums\AppointmentAction;
use App\Enums\AppointmentMode;
use App\Enums\AppointmentPrint;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AssistedPerson;
use App\Models\AppointmentType;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Livewire\Attributes\Async;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Session;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use InteractsWithAppointmentActions;
    use InteractsWithTableSorting;
    use WithPagination;

    /**
     * @var list<int>
     */
    public const array PER_PAGE_OPTIONS = [5, 10, 25, 50, 100];

    /**
     * The filter properties the flyout panel controls, mapped to the column each one narrows.
     *
     * @var array<string, string>
     */
    public const array FILTER_GROUPS = [
        'statuses' => 'status',
        'mode' => 'mode',
        'appointmentTypeIds' => 'appointment_type_id',
        'attendantIds' => 'attendant_id',
    ];

    /**
     * The columns the table can be sorted by.
     *
     * @var list<string>
     */
    public const array SORTABLE_COLUMNS = ['date', 'assisted_person', 'appointment_type', 'status'];

    public string $search = '';

    /**
     * The day listed ('Y-m-d'), today unless the link that opened the page names another one.
     */
    #[Url]
    public string $date = '';

    /**
     * Whether the list shows the appointments from previous days whose attendance was never entered, instead of a date.
     */
    #[Url]
    public bool $pending = false;

    /**
     * @var list<string>
     */
    #[Session('appointments-statuses')]
    public array $statuses = [];

    /**
     * The single mode the list is narrowed to, or an empty string for every mode.
     */
    #[Session('appointments-mode')]
    public string $mode = '';

    /**
     * @var list<string>
     */
    #[Session('appointments-appointment-type-ids')]
    public array $appointmentTypeIds = [];

    /**
     * @var list<string>
     */
    #[Session('appointments-attendant-ids')]
    public array $attendantIds = [];

    #[Session('appointments-per-page')]
    public int $perPage = 5;

    /**
     * The appointments picked to print, as a sheet or on the list, every printable one when left empty.
     *
     * They stay picked while the search changes, so several people can be looked up and picked one after the other.
     *
     * Bound without a request per click: the print button reads it in the browser and the server sees it on the next request.
     *
     * @var list<string>
     */
    public array $selectedPrintIds = [];

    #[Locked]
    public ?int $selectedAppointmentId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', [Appointment::class, Auth::user()->currentTeam]);

        if ($this->pending) {
            $this->date = '';
        } elseif ($this->parsedDate() === null) {
            $this->date = today()->toDateString();
        }
    }

    /**
     * Go back to the first page when the search, the day, the page size or a flyout filter changes.
     */
    public function updated(string $property): void
    {
        if (in_array(Str::before($property, '.'), ['search', 'date', 'perPage', ...array_keys(self::FILTER_GROUPS)], true)) {
            $this->resetPage();
        }
    }

    /**
     * Leave the pending list once a date is picked.
     */
    public function updatedDate(): void
    {
        if ($this->date !== '') {
            $this->pending = false;
        }
    }

    /**
     * List the appointments from previous days whose attendance was never entered in the system.
     */
    public function showPending(): void
    {
        $this->pending = true;
        $this->date = '';
        $this->resetPage();
    }

    /**
     * Go back to listing today's appointments.
     */
    public function hidePending(): void
    {
        $this->pending = false;
        $this->date = today()->toDateString();
        $this->resetPage();
    }

    /**
     * Clear every filter controlled by the flyout panel.
     */
    public function clearFilters(): void
    {
        $this->reset(array_keys(self::FILTER_GROUPS));
        $this->resetPage();
    }

    /**
     * Remove a single selected value from one of the flyout filter groups.
     */
    public function removeFilter(string $group, string|int $value): void
    {
        if (! array_key_exists($group, self::FILTER_GROUPS)) {
            return;
        }

        $this->{$group} = is_array($this->{$group}) ? array_values(array_diff($this->{$group}, [$value])) : '';

        $this->resetPage();
    }

    /**
     * Forget the appointments picked to print.
     *
     * Done here rather than with $set, which empties the picks in the browser right away: a search response still on its
     * way would then bring a row back ticked, with nothing left to untick it.
     */
    public function clearPrintSelection(): void
    {
        $this->reset('selectedPrintIds');
    }

    #[On('appointment-action-confirmed')]
    public function perform(PerformAppointmentAction $performAppointmentAction, int $appointmentId, ?AppointmentAction $action): void
    {
        $appointment = Auth::user()->currentTeam->appointments()->findOrFail($appointmentId);

        $this->performAppointmentAction($performAppointmentAction, $appointment, $action);
    }

    /**
     * Open the flyout with the details and actions of the appointment.
     */
    public function showAppointment(int $appointmentId): void
    {
        $this->selectedAppointmentId = $appointmentId;

        abort_unless($this->selectedAppointment, 404);

        Flux::modal('appointment-details')->show();
    }

    /**
     * Forget the flyout's appointment once it is closed, so later renders skip its queries.
     */
    public function closeAppointment(): void
    {
        $this->selectedAppointmentId = null;
    }

    /**
     * Close the details flyout once its appointment is deleted.
     */
    public function appointmentDeleted(): void
    {
        Flux::modal('appointment-details')->close();

        $this->closeAppointment();
    }

    /**
     * Get the appointment shown in the details flyout.
     */
    #[Computed]
    public function selectedAppointment(): ?Appointment
    {
        if ($this->selectedAppointmentId === null) {
            return null;
        }

        return Auth::user()->currentTeam->appointments()
            ->with(['appointmentType', 'assistedPerson', 'attendant', 'creator', 'record.mentor', 'returnOfRecord'])
            ->find($this->selectedAppointmentId);
    }

    /**
     * Get the date the selected appointment's assisted person was last attended before it.
     */
    #[Computed]
    public function lastVisitOn(): ?CarbonInterface
    {
        return $this->selectedAppointment?->assistedPerson->lastVisitBefore($this->selectedAppointment->scheduled_on);
    }

    /**
     * Get how long the selected appointment's assisted person has been here, while their attendance is not over.
     *
     * Only the arrival is recorded as it happens, so it is the one timestamp this may be measured from.
     */
    #[Computed]
    public function waitingFor(): ?string
    {
        $appointment = $this->selectedAppointment;

        if (! $appointment?->received_at || $appointment->finished_at) {
            return null;
        }

        return $appointment->received_at->diffForHumans(short: true);
    }

    /**
     * Count the appointments from previous days whose attendance was never entered in the system.
     */
    #[Computed]
    public function pendingCount(): int
    {
        return Auth::user()->currentTeam->appointments()->pending()->count();
    }

    /**
     * List the filtered day's appointments that can be printed, within the search and filters, keyed by what prints them:
     * the sheets of who waits for a record, the list of the in-person ones, and both together, without repeating those on
     * both.
     *
     * @return array{sheets: list<int>, list: list<int>, both: list<int>}
     */
    #[Computed]
    public function printIds(): array
    {
        return $this->printableIds();
    }

    /**
     * List the appointments that can stay picked to print: the same as the printable ones, whatever the search.
     *
     * @return array{sheets: list<int>, list: list<int>, both: list<int>}
     */
    #[Computed]
    public function selectablePrintIds(): array
    {
        return $this->search === '' ? $this->printIds : $this->printableIds(except: 'search');
    }

    /**
     * @return array{sheets: list<int>, list: list<int>, both: list<int>}
     */
    private function printableIds(?string $except = null): array
    {
        $printable = fn (Closure $scope): array => $this->pending || ! $this->filteredDate
            ? []
            : $scope($this->filteredAppointments($except))->pluck('id')->all();

        $sheetIds = $printable(fn (HasMany $query) => $query->waitingForRecord());
        $listIds = $printable(fn (HasMany $query) => $query->inPerson());

        return [
            AppointmentPrint::Sheets->value => $sheetIds,
            AppointmentPrint::List->value => $listIds,
            AppointmentPrint::Both->value => array_values(array_unique([...$sheetIds, ...$listIds])),
        ];
    }

    /**
     * Drop the appointments picked to print that can no longer be printed: those of another day, left out by the flyout filters, or whose status changed.
     */
    public function rendering(): void
    {
        $this->selectedPrintIds = array_values(array_intersect($this->selectedPrintIds, $this->selectablePrintIds['both']));
    }

    /**
     * Get the route parameters that name this list, for the pages opened from it to come back to it.
     *
     * @return array{pending: int}|array{date?: string}
     */
    #[Computed]
    public function listParameters(): array
    {
        return $this->pending ? ['pending' => 1] : array_filter(['date' => $this->date]);
    }

    #[Computed]
    public function filteredDate(): ?CarbonInterface
    {
        return $this->parsedDate();
    }

    /**
     * Parse the listed day, or null when no day is picked or it is not a 'Y-m-d' date.
     */
    private function parsedDate(): ?CarbonInterface
    {
        if (! Date::canBeCreatedFromFormat($this->date, 'Y-m-d')) {
            return null;
        }

        return Date::createFromFormat('!Y-m-d', $this->date);
    }

    /**
     * List the days of a month ('Y-m') that have appointments, for the day picker to mark them.
     *
     * @return list<string>
     */
    #[Async]
    #[Renderless]
    public function appointmentDatesIn(string $month): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return [];
        }

        $start = Date::parse("{$month}-01");

        return Auth::user()->currentTeam->appointments()
            ->scheduledBetween($start, $start->copy()->addMonth())
            ->distinct()
            ->pluck('scheduled_on')
            ->map(fn (CarbonInterface $scheduledOn): string => $scheduledOn->toDateString())
            ->all();
    }

    /**
     * Get the appointment types available to filter on.
     *
     * @return Collection<int, AppointmentType>
     */
    #[Computed]
    public function appointmentTypes(): Collection
    {
        return Auth::user()->currentTeam->appointmentTypes()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Get the team members available to filter on as attendants.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function attendants(): Collection
    {
        return Auth::user()->currentTeam->members()->orderBy('name')->get(['users.id', 'users.name']);
    }

    /**
     * Summarize the attendant selection for the collapsed dropdown trigger.
     */
    #[Computed]
    public function attendantFilterLabel(): string
    {
        return match (count($this->attendantIds)) {
            0 => __('All attendants'),
            1 => $this->filterLabel('attendantIds', (string) $this->attendantIds[0]) ?? __('All attendants'),
            default => __(':count selected', ['count' => count($this->attendantIds)]),
        };
    }

    /**
     * Count how many filter values are currently selected in the flyout panel.
     */
    #[Computed]
    public function activeFilterCount(): int
    {
        return array_sum(array_map(
            fn (string $group): int => count($this->selectedFilterValues($group)),
            array_keys(self::FILTER_GROUPS),
        ));
    }

    /**
     * Describe each selected filter value so it can be shown as a removable chip.
     *
     * @return list<array{group: string, value: string, label: string}>
     */
    #[Computed]
    public function activeFilterChips(): array
    {
        $chips = [];

        foreach (array_keys(self::FILTER_GROUPS) as $group) {
            foreach ($this->selectedFilterValues($group) as $value) {
                if ($label = $this->filterLabel($group, (string) $value)) {
                    $chips[] = ['group' => $group, 'value' => (string) $value, 'label' => $label];
                }
            }
        }

        return $chips;
    }

    /**
     * Get the values selected in a filter group, whether it allows many choices or a single one left blank for all.
     *
     * @return list<string>
     */
    private function selectedFilterValues(string $group): array
    {
        return array_values(array_filter((array) $this->{$group}, fn (string $value): bool => $value !== ''));
    }

    /**
     * Resolve the display label for a selected filter value, or null when it no longer exists.
     */
    private function filterLabel(string $group, string $value): ?string
    {
        return match ($group) {
            'statuses' => AppointmentStatus::tryFrom($value)?->label(),
            'mode' => AppointmentMode::tryFrom($value)?->label(),
            'appointmentTypeIds' => $this->appointmentTypes->firstWhere('id', $value)?->name,
            'attendantIds' => $this->attendants->firstWhere('id', $value)?->name,
        };
    }

    /**
     * Count the listed appointments under each status and appointment type, within every other active filter.
     *
     * A group leaves its own selection out, so each option tells how many appointments picking it would add.
     *
     * @return array{statuses: array<string, int>, appointmentTypeIds: array<string, int>}
     */
    #[Computed]
    public function filterCounts(): array
    {
        $counts = [];

        foreach (['statuses', 'appointmentTypeIds'] as $group) {
            $column = self::FILTER_GROUPS[$group];

            $counts[$group] = $this->filteredAppointments(except: $group)->toBase()
                ->select($column)
                ->selectRaw('count(*) as total')
                ->groupBy($column)
                ->pluck('total', $column)
                ->all();
        }

        return $counts;
    }

    /**
     * @return LengthAwarePaginator<int, Appointment>
     */
    #[Computed]
    public function appointments(): LengthAwarePaginator
    {
        return $this->filteredAppointments()
            ->with(['appointmentType', 'assistedPerson', 'attendant', 'record.mentor'])
            ->when($this->sortBy, fn ($query, string $column) => match ($column) {
                'date' => $query->orderBy('scheduled_on', $this->sortDirection),
                'assisted_person' => $query->orderBy(
                    AssistedPerson::withTrashed()->select('name')->whereColumn('assisted_people.id', 'appointments.assisted_person_id'),
                    $this->sortDirection,
                ),
                'appointment_type' => $query->orderBy(
                    AppointmentType::withTrashed()->select('name')->whereColumn('appointment_types.id', 'appointments.appointment_type_id'),
                    $this->sortDirection,
                ),
                'status' => $query->orderByStatus($this->sortDirection),
            })
            ->when($this->statuses === [AppointmentStatus::Waiting->value], fn ($query) => $query->orderBy('received_at'))
            ->when($this->sortBy !== 'date', fn ($query) => $query->orderBy('scheduled_on', $this->pending ? 'asc' : 'desc'))
            ->orderBy('id', 'desc')
            ->paginate(in_array($this->perPage, self::PER_PAGE_OPTIONS, true) ? $this->perPage : self::PER_PAGE_OPTIONS[0]);
    }

    /**
     * Narrow the team's appointments by the search, the day or pending list, and the flyout filters, optionally leaving the search or one filter group out.
     *
     * @return HasMany<Appointment, Team>
     */
    private function filteredAppointments(?string $except = null): HasMany
    {
        return Auth::user()->currentTeam->appointments()
            ->when($except !== 'search' && $this->search !== '', fn ($query) => $query->whereHas(
                'assistedPerson',
                fn ($query) => $query->withTrashed()->matchingName($this->search),
            ))
            ->when($this->pending, fn ($query) => $query->pending())
            ->when($this->filteredDate, fn ($query, CarbonInterface $date) => $query->scheduledOn($date))
            ->tap(function ($query) use ($except) {
                foreach (self::FILTER_GROUPS as $group => $column) {
                    $values = $this->selectedFilterValues($group);

                    $query->when($group !== $except && $values !== [], fn ($query) => $query->whereIn($column, $values));
                }
            });
    }

    public function render()
    {
        return $this->view()->title(__('Appointments'));
    }
}; ?>

<section class="w-full">
    <x-page-header :heading="__('Appointments')" :subheading="__('Appointments scheduled for the assisted people')" :separator="false">
        <div class="flex flex-wrap items-center gap-3">
            <flux:input
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                :placeholder="__('Search by name...')"
                clearable
                class="min-w-0 max-sm:basis-full sm:w-72"
                data-test="appointments-search-input"
            />

            <flux:modal.trigger name="appointments-filters">
                <flux:button icon="funnel" icon:variant="outline" class="shrink-0" data-test="appointments-filters-button">
                    {{ __('Filters') }}
                    @if ($this->activeFilterCount > 0)
                        <flux:badge size="sm" color="blue" inset="top bottom" data-test="appointments-filters-count">{{ $this->activeFilterCount }}</flux:badge>
                    @endif
                </flux:button>
            </flux:modal.trigger>

            <flux:button
                variant="primary"
                icon="plus"
                :href="route('appointments.create', $this->listParameters)"
                wire:navigate
                data-test="appointments-new-button"
                >
                {{ __('New appointment') }}
            </flux:button>
        </div>
    </x-page-header>

    @if (! $this->pending && $this->pendingCount > 0)
        <flux:callout variant="warning" icon="exclamation-triangle" icon:variant="outline" inline class="mb-6" data-test="appointments-pending-callout">
            <flux:callout.heading>
                {{ trans_choice(':count appointment from previous days is still awaiting entry.|:count appointments from previous days are still awaiting entry.', $this->pendingCount) }}
            </flux:callout.heading>

            <x-slot name="actions" class="@md:self-center">
                <flux:button size="sm" wire:click="showPending" data-test="appointments-show-pending">{{ __('Show pending') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    @if ($this->pending || $this->activeFilterChips !== [])
        <div class="mb-4 flex flex-wrap items-center gap-2" data-test="appointments-active-filters">
            @if ($this->pending)
                <flux:badge size="sm" color="amber" data-test="appointments-pending-chip">
                    {{ __('Pending') }}
                    <flux:badge.close wire:click="hidePending" :aria-label="__('Remove filter :filter', ['filter' => __('Pending')])" />
                </flux:badge>
            @endif

            @foreach ($this->activeFilterChips as $chip)
                <flux:badge size="sm" color="zinc">
                    {{ $chip['label'] }}
                    <flux:badge.close
                        wire:click="removeFilter('{{ $chip['group'] }}', {{ Js::from($chip['value']) }})"
                        :aria-label="__('Remove filter :filter', ['filter' => $chip['label']])"
                        data-test="appointments-filter-chip-remove"
                    />
                </flux:badge>
            @endforeach

            @if ($this->activeFilterChips !== [])
                <flux:link
                    as="button"
                    variant="subtle"
                    class="cursor-pointer text-sm"
                    wire:click="clearFilters"
                    data-test="appointments-clear-filters"
                    >
                    {{ __('Clear filters') }}
                </flux:link>
            @endif
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <x-day-picker
            wire:model.live="date"
            allow-all
            markers="appointmentDatesIn"
            :marker-label="__('Day with appointments')"
            data-test="appointments-day-picker"
        />

        @php
            // Picked appointments print even when the search hides them, so they decide what is offered instead of the listed ones.
            // Read from $this: Blade's own $selectedPrintIds still holds the picks that rendering() drops.
            $offeredIds = $this->selectedPrintIds === [] ? $this->printIds : $this->selectablePrintIds;
        @endphp
        @if ($offeredIds['both'] !== [])
            @php
                $printParams = ['date' => $this->filteredDate->toDateString()];
                $printHref = fn (AppointmentPrint $print): string => route('appointments.attendance-sheets', [...$printParams, 'print' => $print->value, 'ids' => $offeredIds[$print->value]]);
                // The main button prints the sheets, or the list when nobody to print waits for one; the dropdown prints the rest when there are both.
                // Picking makes no request, so the browser chooses between them and this is only what the page starts with.
                $mainPrint = $offeredIds['sheets'] !== [] ? AppointmentPrint::Sheets : AppointmentPrint::List;
            @endphp
            {{-- Each option prints the picked appointments of its kind, or all of them when none is picked. Ids always go along, since the print follows the filters.
                 Alpine keeps its state and bindings across Livewire updates, so the key rebuilds it whenever the printable appointments change. --}}
            <div
                wire:key="appointments-print-{{ md5(json_encode([$this->printIds, $this->selectablePrintIds])) }}"
                x-data="{
                    listedIds: {{ Js::from($this->printIds) }},
                    selectableIds: {{ Js::from($this->selectablePrintIds) }},
                    ids(print) {
                        let picked = $wire.selectedPrintIds.map(Number);

                        return picked.length ? this.selectableIds[print].filter((id) => picked.includes(id)) : this.listedIds[print];
                    },
                    available(print) {
                        return print === {{ Js::from(AppointmentPrint::Both->value) }}
                            ? this.available({{ Js::from(AppointmentPrint::Sheets->value) }}) && this.available({{ Js::from(AppointmentPrint::List->value) }})
                            : this.ids(print).length > 0;
                    },
                    main() {
                        return this.available({{ Js::from(AppointmentPrint::Sheets->value) }}) ? {{ Js::from(AppointmentPrint::Sheets->value) }} : {{ Js::from(AppointmentPrint::List->value) }};
                    },
                    url(print) {
                        if (! this.available(print)) {
                            return null;
                        }

                        let url = new URL({{ Js::from(route('appointments.attendance-sheets', $printParams)) }});
                        url.searchParams.set('print', print);
                        this.ids(print).forEach((id) => url.searchParams.append('ids[]', id));

                        return url.href;
                    },
                }"
                class="flex flex-wrap items-center gap-3 sm:ms-auto"
            >
                <flux:link
                    as="button"
                    variant="subtle"
                    class="cursor-pointer text-sm"
                    x-show="$wire.selectedPrintIds.length"
                    x-cloak
                    wire:click="clearPrintSelection"
                    data-test="appointments-clear-print-selection"
                    >
                    {{ __('Clear selection') }}
                </flux:link>

                <flux:button.group>
                    <flux:button
                        :href="$printHref($mainPrint)"
                        x-bind:href="url(main())"
                        x-bind:class="{ 'pointer-events-none opacity-50': ! available(main()) }"
                        target="_blank"
                        data-test="appointments-print-button"
                        >
                        @foreach ([AppointmentPrint::Sheets, AppointmentPrint::List] as $print)
                            <span x-show="main() === {{ Js::from($print->value) }}" @if ($print !== $mainPrint) x-cloak @endif class="flex items-center gap-2">
                                <flux:icon :icon="$print->icon()" variant="outline" class="size-4" />
                                @if ($print === AppointmentPrint::Sheets)
                                    <span x-text="$wire.selectedPrintIds.length ? {{ Js::from(__('Print selected sheets')) }} : {{ Js::from($print->label()) }}">{{ $print->label() }}</span>
                                @else
                                    {{ $print->label() }}
                                @endif
                            </span>
                        @endforeach
                        <flux:badge size="sm" color="amber" inset="top bottom" x-text="ids(main()).length" data-test="appointments-print-count">{{ count($offeredIds[$mainPrint->value]) }}</flux:badge>
                    </flux:button>

                    @if ($offeredIds['sheets'] !== [] && $offeredIds['list'] !== [])
                        <flux:dropdown position="bottom" align="end">
                            <flux:button
                                icon="chevron-down"
                                icon:variant="outline"
                                :aria-label="__('More print options')"
                                x-bind:disabled="! available({{ Js::from(AppointmentPrint::Both->value) }})"
                                data-test="appointments-print-menu"
                            />

                            <flux:menu>
                                @foreach ([AppointmentPrint::List, AppointmentPrint::Both] as $menuPrint)
                                    <flux:menu.item
                                        as="a"
                                        :href="$printHref($menuPrint)"
                                        x-bind:href="url({{ Js::from($menuPrint->value) }})"
                                        x-show="main() !== {{ Js::from($menuPrint->value) }} && available({{ Js::from($menuPrint->value) }})"
                                        target="_blank"
                                        :icon="$menuPrint->icon()"
                                        icon:variant="outline"
                                        data-test="appointments-print-{{ $menuPrint->value }}-item"
                                        >
                                        {{ $menuPrint->label() }}
                                        <x-slot:suffix>
                                            <flux:badge size="sm" color="amber" inset="top bottom" class="ms-auto ps-3" x-text="ids({{ Js::from($menuPrint->value) }}).length">{{ count($offeredIds[$menuPrint->value]) }}</flux:badge>
                                        </x-slot:suffix>
                                    </flux:menu.item>
                                @endforeach
                            </flux:menu>
                        </flux:dropdown>
                    @endif
                </flux:button.group>
            </div>
        @endif
    </div>

    <flux:checkbox.group wire:model="selectedPrintIds" class="mt-4 block">
        <flux:card class="scroll-mt-6 px-4 pb-4 [--flux-bleed:1rem]" id="appointments-table">
            @if ($this->appointments->isNotEmpty())
                @php
                    $pagePrintIds = array_intersect($this->appointments->modelKeys(), $this->printIds['both']);
                @endphp
                <flux:table bleed>
                    <flux:table.columns>
                        @if ($this->printIds['both'] !== [])
                            <flux:table.column class="w-12">
                                {{-- Flux only checks it against the rows when it is created, so the key rebuilds it whenever the rows that can be picked change. --}}
                                <flux:checkbox.all wire:key="appointments-select-all-{{ md5(json_encode($pagePrintIds)) }}" :aria-label="__('Select all to print')" data-test="appointments-select-all-to-print" />
                            </flux:table.column>
                        @endif
                        @unless ($this->filteredDate)
                            <flux:table.column sortable :sorted="$sortBy === 'date'" :direction="$sortDirection" wire:click="sort('date')" data-test="appointments-date-column">{{ __('Date') }}</flux:table.column>
                        @endunless
                        <flux:table.column sortable :sorted="$sortBy === 'assisted_person'" :direction="$sortDirection" wire:click="sort('assisted_person')" data-test="appointments-sort-assisted-person">{{ __('Assisted person') }}</flux:table.column>
                        <flux:table.column sortable :sorted="$sortBy === 'appointment_type'" :direction="$sortDirection" wire:click="sort('appointment_type')" data-test="appointments-sort-appointment-type">{{ __('Appointment') }}</flux:table.column>
                        <flux:table.column sortable :sorted="$sortBy === 'status'" :direction="$sortDirection" wire:click="sort('status')" data-test="appointments-sort-status">{{ __('Status') }}</flux:table.column>
                        <flux:table.column></flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach ($this->appointments as $appointment)
                            <flux:table.row :key="$appointment->id" class="relative cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800" data-test="appointment-row">
                                @if ($this->printIds['both'] !== [])
                                    <flux:table.cell class="relative z-10">
                                        @if (in_array($appointment->id, $pagePrintIds, true))
                                            <flux:checkbox :value="(string) $appointment->id" :checked="in_array((string) $appointment->id, $this->selectedPrintIds, true)" :aria-label="__('Select :name to print', ['name' => $appointment->assistedPerson->name])" data-test="appointment-select-to-print" />
                                        @endif
                                    </flux:table.cell>
                                @endif

                                @unless ($this->filteredDate)
                                    <flux:table.cell>
                                        <div class="text-zinc-800 dark:text-white">{{ $appointment->scheduled_on->format('d/m/Y') }}</div>
                                        <div class="mt-1">{{ $appointment->scheduled_on->translatedFormat('l') }}</div>
                                    </flux:table.cell>
                                @endunless

                                <flux:table.cell>
                                    <button
                                        type="button"
                                        wire:click="showAppointment({{ $appointment->id }})"
                                        class="absolute inset-0 cursor-pointer"
                                        aria-label="{{ __('View appointment details') }}"
                                        data-test="appointment-details-trigger"
                                    ></button>

                                    <div class="flex min-w-0 flex-col gap-0.5">
                                        <div class="font-medium text-zinc-800 dark:text-white">{{ $appointment->assistedPerson->name }}</div>
                                        <div>{{ collect([$appointment->assistedPerson->formatted_age, $appointment->assistedPerson->address_city_line])->filter()->implode(' · ') }}</div>
                                    </div>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <div class="text-zinc-800 dark:text-white">{{ $appointment->appointmentType->name }}</div>
                                    <div class="mt-1 flex items-center gap-1">
                                        <flux:icon :icon="$appointment->mode->icon()" variant="outline" class="size-3.5" />
                                        {{ $appointment->mode->label() }}
                                    </div>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <flux:badge size="sm" :color="$appointment->status->color()" data-test="appointment-status-badge">{{ $appointment->status->label() }}</flux:badge>
                                    @php
                                        $statusContext = match ($appointment->status) {
                                            AppointmentStatus::Scheduled => match (true) {
                                                AppointmentAction::Start->isAvailableFor($appointment) => __('Awaiting entry'),
                                                $appointment->mode->expectsArrival() => __('Not arrived yet'),
                                                default => null,
                                            },
                                            AppointmentStatus::Waiting => $appointment->received_at
                                                ? __('Arrived at :time', ['time' => $appointment->received_at->format('H:i')]).' · '.$appointment->received_at->diffForHumans(short: true)
                                                : null,
                                            AppointmentStatus::InProgress => $appointment->attendant ? __('Attendant: :name', ['name' => $appointment->attendant->name]) : null,
                                            AppointmentStatus::Completed => $appointment->record?->mentor ? __('by :name', ['name' => $appointment->record->mentor->name]) : null,
                                            AppointmentStatus::NoShow => __('Did not show up'),
                                            AppointmentStatus::Canceled => __('Appointment canceled'),
                                        };
                                    @endphp
                                    @if ($statusContext)
                                        <div @class([
                                            'mt-1',
                                            'text-amber-800 dark:text-amber-400' => $appointment->status === AppointmentStatus::Waiting,
                                        ]) data-test="appointment-status-context">{{ $statusContext }}</div>
                                    @endif
                                </flux:table.cell>

                                <flux:table.cell align="end" class="relative z-10">
                                    <x-pages::appointments.action-buttons :appointment="$appointment" :list-parameters="$this->listParameters" size="sm" />
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>

                <div class="@container -mx-4 flex flex-wrap items-center justify-center gap-3 border-t border-zinc-800/10 px-4 pt-3 dark:border-white/20">
                    <flux:pagination :paginator="$this->appointments" scroll-to="#appointments-table" class="contents! @container-normal! *:order-2 [&>:first-child]:order-none [&>:first-child]:font-normal @max-[40rem]:[&>:first-child]:w-full @max-[40rem]:[&>:first-child]:text-center" />

                    <div class="order-1 flex items-center gap-2 @[40rem]:ms-auto">
                        <flux:text class="whitespace-nowrap text-xs">{{ __('Per page') }}</flux:text>
                        <flux:select wire:model.live="perPage" size="xs" data-test="appointments-per-page-select">
                            @foreach ($this::PER_PAGE_OPTIONS as $option)
                                <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                </div>
            @else
                <div class="flex flex-col items-center gap-3 pt-8 pb-4">
                    <flux:text class="text-center text-zinc-500 dark:text-zinc-400">
                        @if ($this->search !== '' || $this->date !== '' || $this->pending || $this->activeFilterCount > 0)
                            {{ __('No appointments match your filters.') }}
                        @else
                            {{ __('No appointments have been scheduled yet.') }}
                        @endif
                    </flux:text>

                    @if ($this->activeFilterCount > 0)
                        <flux:button size="sm" wire:click="clearFilters" data-test="appointments-empty-clear-filters">
                            {{ __('Clear filters') }}
                        </flux:button>
                    @endif
                </div>
            @endif
        </flux:card>
    </flux:checkbox.group>

    <flux:modal name="appointments-filters" flyout variant="floating" class="flex flex-col md:w-112">
        <x-flyout-layout :more-label="__('More filters')">
            <div class="pe-8">
                <flux:heading size="lg">{{ __('Filters') }}</flux:heading>
                <flux:subheading>{{ __('Refine the appointments shown in the list.') }}</flux:subheading>
            </div>

            <flux:checkbox.group wire:model.live.debounce.250ms="statuses" variant="pills" :label="__('Status')" class="*:px-3! *:py-1.5!" data-test="appointments-status-filter">
                @foreach (AppointmentStatus::cases() as $statusOption)
                    <flux:checkbox :value="$statusOption->value" wire:key="status-filter-{{ $statusOption->value }}">
                        {{ $statusOption->label() }}
                        <span class="text-xs opacity-60" data-test="appointments-status-count-{{ $statusOption->value }}">{{ $this->filterCounts['statuses'][$statusOption->value] ?? 0 }}</span>
                    </flux:checkbox>
                @endforeach
            </flux:checkbox.group>

            <flux:radio.group wire:model.live="mode" variant="segmented" :label="__('Mode')" data-test="appointments-mode-filter">
                <flux:radio value="" :label="__('All')" />
                @foreach (AppointmentMode::cases() as $modeOption)
                    <flux:radio :value="$modeOption->value" :label="$modeOption->label()" :icon="$modeOption->icon()" icon:variant="outline" />
                @endforeach
            </flux:radio.group>

            @if ($this->appointmentTypes->isNotEmpty())
                <flux:checkbox.group wire:model.live.debounce.250ms="appointmentTypeIds" variant="pills" :label="__('Appointment type')" class="*:px-3! *:py-1.5!" data-test="appointments-type-filter">
                    @foreach ($this->appointmentTypes as $appointmentType)
                        <flux:checkbox :value="(string) $appointmentType->id" wire:key="type-filter-{{ $appointmentType->id }}">
                            {{ $appointmentType->name }}
                            <span class="text-xs opacity-60" data-test="appointments-type-count-{{ $appointmentType->id }}">{{ $this->filterCounts['appointmentTypeIds'][$appointmentType->id] ?? 0 }}</span>
                        </flux:checkbox>
                    @endforeach
                </flux:checkbox.group>
            @endif

            @if ($this->attendants->isNotEmpty())
                <flux:field>
                    <flux:label>{{ __('Attendant') }}</flux:label>

                    <flux:dropdown position="bottom" align="start" class="w-full">
                        <button
                            type="button"
                            class="flex h-10 w-full items-center rounded-lg border border-zinc-200 border-b-zinc-300/80 bg-white ps-3 pe-3 text-start text-base shadow-xs sm:text-sm dark:border-white/10 dark:bg-white/10"
                            data-picker-trigger
                            data-test="appointments-attendant-filter"
                        >
                            <span class="truncate {{ $this->attendantIds === [] ? 'text-zinc-400' : 'text-zinc-700 dark:text-zinc-300' }}">{{ $this->attendantFilterLabel }}</span>
                            <flux:icon name="chevron-up-down" class="ms-auto size-4 text-zinc-400" />
                        </button>

                        <flux:menu class="max-h-72 min-w-(--button-width) overflow-y-auto">
                            <flux:menu.checkbox.group wire:model.live.debounce.250ms="attendantIds">
                                @foreach ($this->attendants as $attendant)
                                    <flux:menu.checkbox :value="(string) $attendant->id" wire:key="attendant-{{ $attendant->id }}">{{ $attendant->name }}</flux:menu.checkbox>
                                @endforeach
                            </flux:menu.checkbox.group>
                        </flux:menu>
                    </flux:dropdown>
                </flux:field>
            @endif

            <x-slot:footer>
                <div class="flex justify-end gap-2">
                    <flux:button
                        variant="ghost"
                        wire:click="clearFilters"
                        :disabled="$this->activeFilterCount === 0"
                        data-test="appointments-flyout-clear-filters"
                        >
                        {{ __('Clear filters') }}
                    </flux:button>

                    <flux:modal.close>
                        <flux:button variant="primary" data-test="appointments-flyout-done">
                            {{ trans_choice('Show :count appointment|Show :count appointments', $this->appointments->total()) }}
                        </flux:button>
                    </flux:modal.close>
                </div>
            </x-slot:footer>
        </x-flyout-layout>
    </flux:modal>

    <flux:modal name="appointment-details" flyout variant="floating" class="flex flex-col md:w-lg" @close="closeAppointment">
        @if ($selectedAppointment = $this->selectedAppointment)
            @php($assistedPerson = $selectedAppointment->assistedPerson)
            <x-flyout-layout wire:key="appointment-details-{{ $selectedAppointment->id }}" data-test="appointment-details">
                <div class="flex items-start gap-4 pe-8">
                    <div class="min-w-0">
                        <flux:heading size="lg" class="truncate">{{ $assistedPerson->name }}</flux:heading>
                        @if ($assistedPerson->formatted_age || $selectedAppointment->isReturn() || ! $this->lastVisitOn)
                            <div class="mt-0.5 flex flex-wrap items-center gap-2">
                                @if ($assistedPerson->formatted_age)
                                    <flux:text>{{ $assistedPerson->formatted_age }}</flux:text>
                                @endif
                                @if ($selectedAppointment->isReturn())
                                    <flux:badge size="sm" color="sky" data-test="appointment-details-return">{{ __('Return') }}</flux:badge>
                                @elseif (! $this->lastVisitOn)
                                    <flux:badge size="sm" color="purple" data-test="appointment-details-first-visit">{{ __('First visit') }}</flux:badge>
                                @endif
                            </div>
                        @endif

                        @if (! $assistedPerson->trashed() && Auth::user()->can('view', $assistedPerson))
                            <flux:button
                                variant="ghost"
                                size="xs"
                                icon="arrow-top-right-on-square"
                                icon:variant="outline"
                                class="-ms-2 mt-1"
                                :href="route('assisted-people.show', ['assistedPerson' => $assistedPerson])"
                                wire:navigate
                                data-test="appointment-details-assisted-person-link"
                                >
                                {{ __('View registration') }}
                            </flux:button>
                        @endif
                    </div>
                </div>

                @php($contactDetails = array_filter(['phone' => $assistedPerson->formatted_phone, 'envelope' => $assistedPerson->email, 'map-pin' => $assistedPerson->formatted_address]))

                @if ($contactDetails || $this->lastVisitOn)
                    <div class="space-y-2">
                        @foreach ($contactDetails as $icon => $detail)
                            <div class="flex items-start gap-2">
                                <flux:icon :name="$icon" class="mt-0.5 size-4 shrink-0 text-zinc-400 dark:text-zinc-500" />
                                <flux:text class="min-w-0 break-words">{{ $detail }}</flux:text>
                            </div>
                        @endforeach

                        @if ($this->lastVisitOn)
                            <div class="flex items-start gap-2">
                                <flux:icon.clock class="mt-0.5 size-4 shrink-0 text-zinc-400 dark:text-zinc-500" />
                                <flux:text class="min-w-0" data-test="appointment-details-last-visit">
                                    {{ __('Last visit') }}: {{ $this->lastVisitOn->format('d/m/Y') }}
                                    <span class="text-zinc-400 dark:text-zinc-500">({{ $this->lastVisitOn->diffForHumans() }})</span>
                                </flux:text>
                            </div>
                        @endif
                    </div>
                @endif

                <flux:card class="space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:heading class="flex items-center gap-2">
                            <flux:icon.calendar-days class="size-4 shrink-0 text-zinc-400 dark:text-zinc-500" />
                            {{ Str::ucfirst($selectedAppointment->scheduled_on->translatedFormat('l')) }}, {{ $selectedAppointment->scheduled_on->format('d/m/Y') }}
                        </flux:heading>
                        <flux:badge size="sm" :color="$selectedAppointment->status->color()">{{ $selectedAppointment->status->label() }}</flux:badge>
                    </div>

                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm [&>dt]:text-zinc-500 dark:[&>dt]:text-zinc-400 [&>dd]:text-zinc-800 dark:[&>dd]:text-white">
                        <dt>{{ __('Appointment type') }}</dt>
                        <dd>{{ $selectedAppointment->appointmentType->name }}</dd>
                        <dt>{{ __('Mode') }}</dt>
                        <dd>{{ $selectedAppointment->mode->label() }}</dd>
                        @if ($mentor = $selectedAppointment->record?->mentor)
                            <dt>{{ __('Mentor') }}</dt>
                            <dd data-test="appointment-details-mentor">{{ $mentor->name }}</dd>
                        @endif
                    </dl>

                    @if ($selectedAppointment->reason)
                        <div class="space-y-1">
                            <flux:text size="sm">{{ __('Reason for seeking care') }}</flux:text>
                            <flux:text class="rounded-lg bg-zinc-50 px-3 py-2 whitespace-pre-line dark:bg-white/5" data-test="appointment-details-reason">{{ $selectedAppointment->reason }}</flux:text>
                        </div>
                    @endif

                    @if ($selectedAppointment->notes)
                        <div class="space-y-1">
                            <flux:text size="sm">{{ __('Notes') }}</flux:text>
                            <flux:text class="rounded-lg bg-zinc-50 px-3 py-2 whitespace-pre-line dark:bg-white/5">{{ $selectedAppointment->notes }}</flux:text>
                        </div>
                    @endif

                    <div class="border-t border-zinc-100 pt-4 dark:border-white/5">
                        <x-appointments.timeline :appointment="$selectedAppointment" :waiting-for="$this->waitingFor" />
                    </div>
                </flux:card>

                @php($opensRecord = $selectedAppointment->usesRecord() && $selectedAppointment->status === AppointmentStatus::Completed)

                {{-- The footer only earns its place once it has a button to show. --}}
                @if ($opensRecord || AppointmentAction::availableFor($selectedAppointment, auth()->user()) !== [])
                    <x-slot:footer data-test="appointment-details-actions">
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <x-pages::appointments.action-buttons :appointment="$selectedAppointment" :list-parameters="$this->listParameters" edit-as="button" menu-first menu-apart emphasize-main class="flex-wrap" />

                            @if ($opensRecord)
                                <flux:button
                                    variant="primary"
                                    icon="clipboard-document-list"
                                    icon:variant="outline"
                                    :href="route('appointments.attend', ['appointment' => $selectedAppointment, ...$this->listParameters])"
                                    wire:navigate
                                    data-test="appointment-details-record-button"
                                    >
                                    {{ __('Open appointment record') }}
                                </flux:button>
                            @endif
                        </div>
                    </x-slot:footer>
                @endif
            </x-flyout-layout>
        @endif
    </flux:modal>

    <livewire:appointments.delete-appointment-modal @appointment-deleted="appointmentDeleted" />
    <livewire:appointments.confirm-appointment-action-modal />
</section>
