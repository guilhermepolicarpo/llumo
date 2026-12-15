<?php

use App\Concerns\InteractsWithTableSorting;
use App\Models\AssistedPerson;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use InteractsWithTableSorting;
    use WithPagination;

    /**
     * @var list<int>
     */
    public const array PER_PAGE_OPTIONS = [5, 10, 25, 50, 100];

    /**
     * The columns the table can be sorted by.
     *
     * @var list<string>
     */
    public const array SORTABLE_COLUMNS = ['name', 'address', 'age'];

    public string $search = '';

    /**
     * Whether the list shows the deleted assisted people, who can be restored, instead of the active ones.
     */
    public bool $showDeleted = false;

    #[Session('assisted-people-per-page')]
    public int $perPage = 5;

    /**
     * Whether the user may merge duplicate registrations, which adds the merge action to each row's menu. Worked
     * out once: opening and merging authorize again on the server.
     */
    #[Locked]
    public bool $canMerge = false;

    /**
     * Whether the delete confirmation is open, bound to it so the browser opens it without a request.
     */
    public bool $confirmingDeletion = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', [AssistedPerson::class, Auth::user()->currentTeam]);

        $this->canMerge = Gate::allows('mergeAny', [AssistedPerson::class, Auth::user()->currentTeam]);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedShowDeleted(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, AssistedPerson>
     */
    #[Computed]
    public function assistedPeople(): LengthAwarePaginator
    {
        return Auth::user()->currentTeam->assistedPeople()
            ->withCount('completedAppointments')
            ->withMax('completedAppointments as last_visit_on', 'scheduled_on')
            ->when($this->showDeleted, fn ($query) => $query->onlyTrashed())
            ->when($this->search !== '', fn ($query) => $query->matchingName($this->search))
            ->when($this->sortBy, fn ($query, string $column) => match ($column) {
                'name' => $query->orderBy('name', $this->sortDirection),
                'address' => $query->orderBy('city', $this->sortDirection)->orderBy('street', $this->sortDirection),
                'age' => $query->orderByRaw('birth_date is null')->orderBy('birth_date', $this->sortDirection === 'asc' ? 'desc' : 'asc'),
            })
            ->when($this->showDeleted, fn ($query) => $query->orderBy('deleted_at', 'desc'))
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(in_array($this->perPage, self::PER_PAGE_OPTIONS, true) ? $this->perPage : self::PER_PAGE_OPTIONS[0]);
    }

    /**
     * Summarize the assisted person for the delete confirmation, so it can tell apart two people with similar
     * names: their birth date and phone, and how much history deleting them would hide.
     *
     * @return array{id: int, question: string, name: string, details: string, history: string, hasHistory: bool}
     */
    protected function deletionSummary(AssistedPerson $person): array
    {
        $completedCount = (int) $person->completed_appointments_count;

        $history = $completedCount > 0
            ? trans_choice(':count completed appointment, the last one on :date|:count completed appointments, the last one on :date', $completedCount, [
                'date' => Date::parse($person->last_visit_on)->format('d/m/Y'),
            ])
            : __('No completed appointments. Registered on :date at :time.', [
                'date' => $person->created_at?->format('d/m/Y'),
                'time' => $person->created_at?->format('H:i'),
            ]);

        return [
            'id' => $person->id,
            'question' => __('Are you sure you want to delete :name? You can restore them later from the deleted assisted people.', ['name' => $person->name]),
            'name' => $person->name,
            'details' => $person->identifying_details,
            'history' => $history,
            'hasHistory' => $completedCount > 0,
        ];
    }

    /**
     * Delete the assisted person confirmed in the dialog, which opens on the client with the data already on the page.
     */
    public function deleteAssistedPerson(int $assistedPersonId): void
    {
        $assistedPerson = Auth::user()->currentTeam->assistedPeople()->findOrFail($assistedPersonId);

        Gate::authorize('delete', $assistedPerson);

        $assistedPerson->delete();

        $this->confirmingDeletion = false;

        Flux::toast(variant: 'success', text: __('Assisted person deleted.'));
    }

    /**
     * Restore a deleted assisted person, bringing their history back with them.
     */
    public function restoreAssistedPerson(int $assistedPersonId): void
    {
        $assistedPerson = Auth::user()->currentTeam->assistedPeople()->onlyTrashed()->findOrFail($assistedPersonId);

        Gate::authorize('restore', $assistedPerson);

        $assistedPerson->restore();

        Flux::toast(variant: 'success', text: __('Assisted person restored.'));
    }

    public function render()
    {
        return $this->view()->title(__('Assisted people'));
    }
}; ?>

<section class="w-full" x-data="{ deleting: null }">
    <x-page-header :heading="__('Assisted people')" :subheading="__('People assisted by this Spiritist Center')" :separator="false">

        <div class="flex flex-wrap items-center gap-3">
            <flux:input
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                :placeholder="__('Search by name...')"
                clearable
                class="max-sm:basis-full sm:w-64"
                data-test="assisted-people-search-input"
            />

            <flux:switch wire:model.live="showDeleted" :label="__('Deleted')" align="left" data-test="assisted-people-deleted-toggle" />

            <flux:button
                variant="primary"
                icon="plus"
                :href="route('assisted-people.create')"
                wire:navigate
                data-test="assisted-people-new-button"
                >
                {{ __('New assisted person') }}
            </flux:button>
        </div>
    </x-page-header>

    <flux:card class="scroll-mt-6 px-4 pb-4 [--flux-bleed:1rem]" id="assisted-people-table">
        @if ($this->assistedPeople->isNotEmpty())
            <flux:table bleed>
                <flux:table.columns>
                    <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')" data-test="assisted-people-sort-name">{{ __('Name') }}</flux:table.column>
                    <flux:table.column sortable :sorted="$sortBy === 'address'" :direction="$sortDirection" wire:click="sort('address')" data-test="assisted-people-sort-address">{{ __('Address') }}</flux:table.column>
                    <flux:table.column sortable :sorted="$sortBy === 'age'" :direction="$sortDirection" wire:click="sort('age')" data-test="assisted-people-sort-age">{{ __('Age') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->assistedPeople as $person)
                        <flux:table.row :key="$person->id" @class(['relative', 'cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800' => ! $person->trashed()]) data-test="assisted-person-row">
                            <flux:table.cell>
                                @unless ($person->trashed())
                                    <a
                                        href="{{ route('assisted-people.show', ['assistedPerson' => $person]) }}"
                                        wire:navigate
                                        class="absolute inset-0"
                                        aria-label="{{ __('View history of :name', ['name' => $person->name]) }}"
                                        data-test="assisted-person-history-link"
                                    ></a>
                                @endunless

                                <div class="flex min-w-0 flex-col gap-0.5">
                                    <div class="font-medium text-zinc-800 dark:text-white">{{ $person->name }}</div>
                                    @if ($person->email)
                                        <div>{{ $person->email }}</div>
                                    @endif
                                    @if ($person->formatted_phone)
                                        <div>{{ $person->formatted_phone }}</div>
                                    @endif
                                    @if ($person->trashed())
                                        <div class="text-red-600 dark:text-red-400">{{ __('Deleted on :date', ['date' => $person->deleted_at->format('d/m/Y')]) }}</div>
                                    @endif
                                </div>
                            </flux:table.cell>

                            <flux:table.cell>
                                <div class="text-zinc-800 dark:text-white">{{ $person->address_line ?? '—' }}</div>
                                <div class="mt-1">{{ $person->address_city_line ?? '—' }}</div>
                            </flux:table.cell>

                            <flux:table.cell>
                                <div class="text-zinc-800 dark:text-white">{{ $person->formatted_age ?? '—' }}</div>
                                <div class="mt-1">{{ $person->birth_date?->format('d/m/Y') ?? '—' }}</div>
                            </flux:table.cell>

                            <flux:table.cell align="end" class="relative z-10">
                                @if ($person->trashed())
                                    <flux:button
                                        size="sm"
                                        icon="arrow-uturn-left"
                                        icon:variant="outline"
                                        wire:click="restoreAssistedPerson({{ $person->id }})"
                                        data-test="assisted-person-restore-button"
                                        >
                                        {{ __('Restore') }}
                                    </flux:button>
                                @else
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" icon:variant="outline" :aria-label="__('More actions')" data-test="assisted-person-actions-trigger" />
                                        <flux:menu>
                                            <flux:menu.item as="a" href="{{ route('assisted-people.show', ['assistedPerson' => $person]) }}" wire:navigate icon="clock" icon:variant="outline" data-test="assisted-person-history-menu-item">
                                                {{ __('View history') }}
                                            </flux:menu.item>
                                            <flux:menu.item as="a" href="{{ route('assisted-people.edit', ['assistedPerson' => $person]) }}" wire:navigate icon="pencil" icon:variant="outline" data-test="assisted-person-edit-menu-item">
                                                {{ __('Edit') }}
                                            </flux:menu.item>
                                            @if ($canMerge)
                                                <flux:menu.item
                                                    icon="arrows-pointing-in"
                                                    icon:variant="outline"
                                                    x-on:click="$dispatch('open-merge-assisted-person', {{ \Illuminate\Support\Js::from(['id' => $person->id, 'name' => $person->name]) }})"
                                                    data-test="assisted-person-merge-menu-item"
                                                    >
                                                    {{ __('Merge duplicate') }}
                                                </flux:menu.item>
                                            @endif
                                            <flux:menu.item
                                                variant="danger"
                                                icon="trash"
                                                icon:variant="outline"
                                                x-on:click="deleting = {{ \Illuminate\Support\Js::from($this->deletionSummary($person)) }}; $wire.confirmingDeletion = true"
                                                data-test="assisted-person-delete-menu-item"
                                                >
                                                {{ __('Delete') }}
                                            </flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            <div class="@container -mx-4 flex flex-wrap items-center justify-center gap-3 border-t border-zinc-800/10 px-4 pt-3 dark:border-white/20">
                <flux:pagination :paginator="$this->assistedPeople" scroll-to="#assisted-people-table" class="contents! @container-normal! *:order-2 [&>:first-child]:order-none [&>:first-child]:font-normal @max-[40rem]:[&>:first-child]:w-full @max-[40rem]:[&>:first-child]:text-center" />

                <div class="order-1 flex items-center gap-2 @[40rem]:ms-auto">
                    <flux:text class="whitespace-nowrap text-xs">{{ __('Per page') }}</flux:text>
                    <flux:select wire:model.live="perPage" size="xs" data-test="assisted-people-per-page-select">
                        @foreach ($this::PER_PAGE_OPTIONS as $option)
                            <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </div>
        @else
            <flux:text class="pt-8 pb-4 text-center text-zinc-500 dark:text-zinc-400">
                @if ($this->search !== '')
                    {{ __('No assisted people match your search.') }}
                @elseif ($showDeleted)
                    {{ __('No deleted assisted people.') }}
                @else
                    {{ __('No assisted people have been registered yet.') }}
                @endif
            </flux:text>
        @endif
    </flux:card>

    <flux:modal wire:model.self="confirmingDeletion" name="delete-assisted-person" focusable class="max-w-lg">
        <form wire:submit="deleteAssistedPerson(deleting.id)" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete assisted person') }}</flux:heading>
                <flux:subheading x-text="deleting?.question"></flux:subheading>
            </div>

            <div class="space-y-1 rounded-lg border border-zinc-200 p-3 dark:border-white/10" data-test="delete-assisted-person-summary">
                <flux:text class="font-medium text-zinc-800 dark:text-white" x-text="deleting?.name"></flux:text>
                <flux:text x-show="deleting?.details" x-text="deleting?.details"></flux:text>
                <flux:text x-text="deleting?.history"></flux:text>
            </div>

            <div x-show="deleting?.hasHistory">
                <flux:callout icon="exclamation-triangle" color="amber">
                    <flux:callout.heading>{{ __('This person has a history') }}</flux:callout.heading>
                    <flux:callout.text>
                        @if ($canMerge)
                            {{ __('If this is a duplicate registration, use "Merge duplicate" in the menu of the one to keep, so no appointment is lost.') }}
                        @else
                            {{ __('If this is a duplicate registration, delete the newer one instead, so the history stays visible.') }}
                        @endif
                    </flux:callout.text>
                </flux:callout>
            </div>

            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" type="submit" data-test="delete-assisted-person-confirm">
                    {{ __('Delete assisted person') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    @if ($canMerge)
        <livewire:assisted-people.merge-assisted-person-modal />
    @endif
</section>
