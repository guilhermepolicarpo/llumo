{{-- Tells why a type cannot be scheduled on a date; only as a warning while an appointment already there is kept. --}}
@props(['block', 'testPrefix', 'dates' => null])

<flux:callout
    :variant="$block['blocks'] ? 'danger' : 'warning'"
    :icon="$block['blocks'] ? 'no-symbol' : 'exclamation-triangle'"
    icon:variant="outline"
    data-test="{{ $testPrefix }}-blocked"
>
    <flux:callout.heading>{{ $block['message'] }}</flux:callout.heading>

    @if ($dates?->hasActualContent())
        <flux:callout.text>
            {{ __('Next dates:') }}
            <span class="mt-2 flex flex-wrap gap-1">{{ $dates }}</span>
        </flux:callout.text>
    @endif
</flux:callout>
