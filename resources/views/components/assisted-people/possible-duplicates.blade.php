{{--
    Warns that the assisted person being registered may already exist, listing the possible duplicates found by
    InteractsWithAssistedPersonForm. On the create page each one links to its history; inside the appointment
    form (selectable) each one can be picked instead of creating someone new, on the client, through the same
    event a newly created person is selected with.
--}}
@props([
    'duplicates' => [],
    'selectable' => false,
])

@if ($duplicates)
    <flux:callout icon="exclamation-triangle" color="amber" data-test="assisted-person-possible-duplicates">
        <flux:callout.heading>
            {{ trans_choice('An assisted person with similar details is already registered|:count assisted people with similar details are already registered', count($duplicates)) }}
        </flux:callout.heading>

        <flux:callout.text>
            {{ $selectable
                ? __('Choose the existing registration. Create a new one only if it is someone else.')
                : __('Open the existing registration. Create a new one only if it is someone else.') }}
        </flux:callout.text>

        <ul class="mt-2 divide-y divide-amber-800/10 dark:divide-white/10">
            @foreach ($duplicates as $duplicate)
                <li class="flex items-center justify-between gap-3 py-2" wire:key="possible-duplicate-{{ $duplicate['id'] }}">
                    <div class="min-w-0 text-sm">
                        <div class="font-medium text-zinc-800 dark:text-white">{{ $duplicate['name'] }}</div>
                        <div>{{ collect([$duplicate['details'], $duplicate['history']])->filter()->implode(' · ') }}</div>
                    </div>

                    @if ($selectable)
                        <flux:button
                            size="sm"
                            x-on:click="$dispatch('assisted-person-created', { assistedPersonId: {{ $duplicate['id'] }} }); $flux.modal('create-assisted-person').close()"
                            data-test="assisted-person-use-existing-button"
                            >
                            {{ __('Use this person') }}
                        </flux:button>
                    @else
                        <flux:button
                            size="sm"
                            :href="route('assisted-people.show', ['assistedPerson' => $duplicate['id']])"
                            wire:navigate
                            data-test="assisted-person-open-existing-button"
                            >
                            {{ __('Open') }}
                        </flux:button>
                    @endif
                </li>
            @endforeach
        </ul>
    </flux:callout>
@endif
