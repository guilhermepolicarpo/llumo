@use('Illuminate\Support\Number')

@props(['raised', 'goal'])

@php
    $format = fn (int $amount): string => Number::currency($amount, in: 'BRL', locale: app()->getLocale(), precision: 0);
    $rays = 8;
    $litRays = min($raised / $goal, 1) * $rays;
@endphp

{{-- The sun lights up clockwise, ray by ray, as the month's support gets closer to the goal. --}}
<svg
    viewBox="0 0 600 600"
    fill="none"
    stroke="currentColor"
    stroke-width="20"
    stroke-linecap="round"
    role="img"
    aria-label="{{ __(':raised raised of a goal of :goal', ['raised' => $format($raised), 'goal' => $format($goal)]) }}"
    {{ $attributes->class('text-white') }}
>
    <circle cx="300" cy="300" r="150" fill="currentColor" stroke="none" />

    @for ($ray = 0; $ray < $rays; $ray++)
        @php($lit = max(0, min(1, $litRays - $ray)))

        <g transform="rotate({{ $ray * 360 / $rays }} 300 300)">
            <path d="M300 86V16" class="text-blue-500" stroke="currentColor" />

            @if ($lit > 0)
                <path d="M300 86V16" pathLength="1" stroke-dasharray="{{ $lit }} 2" data-test="support-meter-lit-ray" />
            @endif
        </g>
    @endfor

    <g stroke="none" text-anchor="middle">
        <text x="300" y="302" font-size="68" font-weight="500" letter-spacing="-2.4" class="fill-blue-700">{{ $format($raised) }}</text>
        <text x="300" y="346" font-size="26" class="fill-zinc-600">{{ __('of :goal', ['goal' => $format($goal)]) }}</text>
    </g>
</svg>
