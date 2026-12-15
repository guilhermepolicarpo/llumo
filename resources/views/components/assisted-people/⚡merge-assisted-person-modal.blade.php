<?php

use App\Actions\AssistedPeople\MergeAssistedPeople;
use App\Concerns\InteractsWithAssistedPersonPicker;
use App\Enums\AppointmentStatus;
use App\Models\AssistedPerson;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use InteractsWithAssistedPersonPicker;

    /**
     * The registration that is kept, whose history page opens this modal.
     */
    #[Locked]
    public AssistedPerson $assistedPerson;

    /**
     * Merge the chosen duplicate into the kept registration and reload its history.
     */
    public function mergeAssistedPeople(MergeAssistedPeople $mergeAssistedPeople): void
    {
        $this->validate(['assistedPersonId' => ['required', 'integer']], [], ['assistedPersonId' => __('duplicate registration')]);

        $duplicate = Auth::user()->currentTeam->assistedPeople()->findOrFail($this->assistedPersonId);

        Gate::authorize('merge', $this->assistedPerson);
        Gate::authorize('merge', $duplicate);

        $mergeAssistedPeople->handle($this->assistedPerson, $duplicate);

        Flux::toast(variant: 'success', text: __('Registrations merged.'));

        $this->redirectRoute('assisted-people.show', ['assistedPerson' => $this->assistedPerson], navigate: true);
    }

    /**
     * Summarize a registration for the side-by-side comparison before merging.
     *
     * @return array{name: string, details: list<string>, history: string}
     */
    public function summary(AssistedPerson $person): array
    {
        $completedCount = $person->appointments()->where('status', AppointmentStatus::Completed)->count();
        $upcomingCount = $person->appointments()->upcoming()->takingPlace()->count();

        return [
            'name' => $person->name,
            'details' => array_values(array_filter([
                $person->birth_date ? __('Born on :date', ['date' => $person->birth_date->format('d/m/Y')]) : null,
                $person->formatted_phone,
                $person->email,
                $person->address_summary,
            ])),
            'history' => collect([
                trans_choice('{0} No completed appointments|{1} :count completed appointment|[2,*] :count completed appointments', $completedCount),
                $upcomingCount > 0 ? trans_choice(':count upcoming appointment|:count upcoming appointments', $upcomingCount) : null,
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
        return [$this->assistedPerson->id];
    }
}; ?>

<flux:modal name="merge-assisted-person" flyout variant="floating" class="flex flex-col md:w-xl">
    <form wire:submit="mergeAssistedPeople" class="flex min-h-0 flex-1 flex-col">
        <x-flyout-layout>
            <div class="pe-8">
                <flux:heading size="lg">{{ __('Merge duplicate registration') }}</flux:heading>
                <flux:subheading>
                    {{ __('Choose the other registration of :name. Its appointments, records and loans move to this one, which also takes the details it lacks, and the other registration is deleted.', ['name' => $assistedPerson->name]) }}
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

            @if ($this->selectedAssistedPerson)
                <div class="grid gap-3 sm:grid-cols-2" data-test="merge-assisted-people-comparison">
                    @foreach ([
                        ['title' => __('Kept'), 'color' => 'green', 'person' => $assistedPerson],
                        ['title' => __('Merged and deleted'), 'color' => 'red', 'person' => $this->selectedAssistedPerson],
                    ] as $side)
                        @php($summary = $this->summary($side['person']))
                        <div class="space-y-1 rounded-lg border border-zinc-200 p-3 text-sm dark:border-white/10">
                            <flux:badge size="sm" :color="$side['color']">{{ $side['title'] }}</flux:badge>
                            <div class="pt-1 font-medium text-zinc-800 dark:text-white">{{ $summary['name'] }}</div>
                            @foreach ($summary['details'] as $detail)
                                <div class="text-zinc-500 dark:text-zinc-400">{{ $detail }}</div>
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
