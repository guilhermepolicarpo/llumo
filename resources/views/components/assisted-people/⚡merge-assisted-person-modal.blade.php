<?php

use App\Actions\AssistedPeople\MergeAssistedPeople;
use App\Concerns\InteractsWithAssistedPersonPicker;
use App\Models\AssistedPerson;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use InteractsWithAssistedPersonPicker;

    /**
     * The id of the registration that is kept, set in the browser by the open-merge-assisted-person event that the
     * list and the history page dispatch. Nothing is trusted until the merge, which looks it up in the current team
     * and authorizes it.
     */
    public ?int $keptAssistedPersonId = null;

    /**
     * Whether the modal is open, bound to it so the browser opens it without a request.
     */
    public bool $open = false;

    /**
     * Get the kept registration, among the current team's.
     */
    #[Computed]
    public function keptAssistedPerson(): ?AssistedPerson
    {
        return $this->keptAssistedPersonId === null ? null : Auth::user()->currentTeam->assistedPeople()->find($this->keptAssistedPersonId);
    }

    /**
     * Clear the chosen duplicate, the search and any error once the modal closes, so it opens clean next time.
     */
    public function resetMergeForm(): void
    {
        $this->resetValidation();
        $this->clearAssistedPerson();
        $this->reset('assistedPersonSearch');
    }

    /**
     * Merge the chosen duplicate into the kept registration and open its history.
     */
    public function mergeAssistedPeople(MergeAssistedPeople $mergeAssistedPeople): void
    {
        $this->validate(['assistedPersonId' => ['required', 'integer']], [], ['assistedPersonId' => __('duplicate registration')]);

        $team = Auth::user()->currentTeam;
        $kept = $team->assistedPeople()->findOrFail($this->keptAssistedPersonId);
        $duplicate = $team->assistedPeople()->findOrFail($this->assistedPersonId);

        Gate::authorize('merge', $kept);
        Gate::authorize('merge', $duplicate);

        $mergeAssistedPeople->handle($kept, $duplicate);

        Flux::toast(variant: 'success', text: __('Registrations merged.'));

        $this->redirectRoute('assisted-people.show', ['assistedPerson' => $kept], navigate: true);
    }

    /**
     * Summarize a registration for the side-by-side comparison before merging.
     *
     * @return array{name: string, details: list<string>, history: string}
     */
    protected function summary(AssistedPerson $person): array
    {
        $person->loadCount(['completedAppointments', 'appointments as upcoming_appointments_count' => fn ($query) => $query->upcoming()]);

        return [
            'name' => $person->name,
            'details' => array_values(array_filter([$person->identifying_details, $person->email, $person->address_summary])),
            'history' => collect([
                $person->completed_appointments_summary,
                $person->upcoming_appointments_count > 0 ? trans_choice(':count upcoming appointment|:count upcoming appointments', $person->upcoming_appointments_count) : null,
            ])->filter()->implode(' · '),
        ];
    }

    /**
     * The kept registration is never offered as its own duplicate.
     *
     * @return list<int>
     */
    protected function assistedPeopleLeftOutOfPicker(): array
    {
        return $this->keptAssistedPersonId === null ? [] : [$this->keptAssistedPersonId];
    }
}; ?>

<div
    x-data="{ keptName: null }"
    x-on:open-merge-assisted-person.window="
        keptName = $event.detail.name;
        $wire.keptAssistedPersonId = $event.detail.id;
        $wire.open = true;
    "
>
    <flux:modal wire:model.self="open" x-on:close="if ($wire.assistedPersonId !== null || $wire.assistedPersonSearch !== '') $wire.resetMergeForm()" flyout variant="floating" class="flex flex-col md:w-xl">
        <form wire:submit="mergeAssistedPeople" class="flex min-h-0 flex-1 flex-col">
            <x-flyout-layout>
                <div class="pe-8">
                    <flux:heading size="lg">{{ __('Merge duplicate registration') }}</flux:heading>
                    <flux:subheading>
                        @php($description = __('Choose the other registration of :name. Its appointments, records and loans move to this one, which also takes the details it lacks, and the other registration is deleted.', ['name' => '__NAME__']))
                        {{ \Illuminate\Support\Str::before($description, '__NAME__') }}<span x-text="keptName"></span>{{ \Illuminate\Support\Str::after($description, '__NAME__') }}
                    </flux:subheading>
                </div>

                <x-assisted-person-combobox
                    :label="__('Duplicate registration')"
                    :selected="$this->selectedAssistedPerson"
                    :search="$assistedPersonSearch"
                    :suggestions="$this->assistedPersonSuggestions"
                    :registrable="false"
                    test-prefix="merge"
                />

                @if ($this->selectedAssistedPerson && $this->keptAssistedPerson)
                    <div class="grid gap-3 sm:grid-cols-2" data-test="merge-assisted-people-comparison">
                        @foreach ([
                            ['title' => __('Kept'), 'color' => 'green', 'person' => $this->keptAssistedPerson],
                            ['title' => __('Merged and deleted'), 'color' => 'red', 'person' => $this->selectedAssistedPerson],
                        ] as $side)
                            @php($summary = $this->summary($side['person']))
                            <div wire:key="merge-side-{{ $side['person']->id }}" class="space-y-1 rounded-lg border border-zinc-200 p-3 text-sm dark:border-white/10">
                                <flux:badge size="sm" :color="$side['color']">{{ $side['title'] }}</flux:badge>
                                <div class="pt-1 font-medium text-zinc-800 dark:text-white">{{ $summary['name'] }}</div>
                                @foreach ($summary['details'] as $detail)
                                    <div wire:key="merge-side-{{ $side['person']->id }}-detail-{{ $loop->index }}" class="text-zinc-500 dark:text-zinc-400">{{ $detail }}</div>
                                @endforeach
                                <div class="text-zinc-800 dark:text-white">{{ $summary['history'] }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <x-slot:footer>
                    <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                        <flux:modal.close>
                            <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="primary" type="submit" :disabled="! $this->selectedAssistedPerson" data-test="merge-assisted-people-confirm">
                            {{ __('Merge registrations') }}
                        </flux:button>
                    </div>
                </x-slot:footer>
            </x-flyout-layout>
        </form>
    </flux:modal>
</div>
