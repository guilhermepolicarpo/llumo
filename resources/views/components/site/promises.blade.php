@props(['promises'])

<ul {{ $attributes->class('flex flex-col') }}>
    @foreach ($promises as $promise)
        <li>
            <h3 class="text-[clamp(1.375rem,2.2vw,1.875rem)] leading-tight font-medium tracking-[-0.015em]">{{ $promise['title'] }}</h3>
            <p class="mt-2.5 max-w-170 leading-6.5 text-pretty text-white/70">{{ $promise['description'] }}</p>
        </li>
    @endforeach
</ul>
