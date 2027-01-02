<span {{ $attributes->class('flex items-center gap-2.5') }}>
    <span class="flex size-8 items-center justify-center rounded-md bg-white text-blue-700">
        <x-app-logo-icon aria-hidden="true" class="size-5 fill-none stroke-current" />
    </span>
    <span class="text-lg font-bold">{{ config('app.name', 'Laravel') }}</span>
</span>
