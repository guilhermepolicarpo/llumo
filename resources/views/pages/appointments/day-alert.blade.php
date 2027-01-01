{{-- Tells why a date does not suit a type: as an error when it blocks the appointment, or only as a warning. --}}
@props(['alert', 'testPrefix', 'dates' => null])

<flux:callout
    :variant="$alert['blocks'] ? 'danger' : 'warning'"
    :icon="$alert['blocks'] ? 'no-symbol' : 'exclamation-triangle'"
    icon:variant="outline"
    data-test="{{ $testPrefix }}-{{ $alert['blocks'] ? 'blocked' : 'not-offered' }}"
>
    <flux:callout.heading>{{ $alert['message'] }}</flux:callout.heading>

    @if ($dates?->hasActualContent())
        <flux:callout.text>
            {{ __('Next dates:') }}
            <span class="mt-2 flex flex-wrap gap-1">{{ $dates }}</span>
        </flux:callout.text>
    @endif
</flux:callout>
