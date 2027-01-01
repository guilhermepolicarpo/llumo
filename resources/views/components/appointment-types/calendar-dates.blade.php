{{--
    The month calendar on which the dates of each appointment type are set, bound with wire:model to a map of 'Y-m-d'
    days to lists of type ids. The behaviour lives in the calendarDates Alpine component (resources/js/calendar-dates.js).
--}}
@props(['appointmentTypes'])

<div
    x-data="calendarDates({
        today: @js(today()->toDateString()),
        locale: @js(str_replace('_', '-', app()->getLocale())),
        types: @js((object) $appointmentTypes->mapWithKeys(fn ($appointmentType) => [(string) $appointmentType->id => [
            'name' => $appointmentType->name,
            'clashesWith' => $appointmentTypes->filter($appointmentType->clashesWith(...))->map(fn ($other) => (string) $other->id)->values()->all(),
        ]])->all()),
        clashHint: @js(__('An exclusive day takes no other type with a record.')),
    })"
    x-modelable="value"
    {{ $attributes->class('space-y-6') }}
>
    <flux:select x-model="typeId" :label="__('Appointment type')" data-test="calendar-dates-type-select">
        @foreach ($appointmentTypes as $appointmentType)
            <flux:select.option :value="(string) $appointmentType->id">{{ $appointmentType->name }}</flux:select.option>
        @endforeach
    </flux:select>

    <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-3 dark:border-white/10">
        <div class="flex items-center gap-1">
            <span class="grow ps-1 text-sm font-semibold text-zinc-800 dark:text-white" x-text="monthLabel" aria-live="polite"></span>
            <flux:button size="sm" variant="ghost" square icon="chevron-left" icon:variant="outline" x-on:click="showMonth(-1)" x-bind:disabled="! canShowPrevious" :aria-label="__('Previous month')" data-test="calendar-dates-previous-month" />
            <flux:button size="sm" variant="ghost" square icon="chevron-right" icon:variant="outline" x-on:click="showMonth(1)" :aria-label="__('Next month')" data-test="calendar-dates-next-month" />
        </div>

        <div class="grid grid-cols-7 text-center text-xs font-medium text-zinc-500 dark:text-zinc-400" aria-hidden="true">
            <template x-for="(weekday, index) in weekdays" :key="index">
                <span x-text="weekday"></span>
            </template>
        </div>

        <div class="grid grid-cols-7 gap-0.5" x-on:keydown="navigate($event)">
            <template x-for="day in days" :key="day.iso">
                <button
                    type="button"
                    x-on:click="toggle(day)"
                    x-bind:data-day="day.iso"
                    x-bind:tabindex="day.iso === focused ? 0 : -1"
                    x-bind:aria-label="day.label"
                    x-bind:title="day.title"
                    x-bind:aria-pressed="day.chosen"
                    x-bind:aria-current="day.isToday ? 'date' : null"
                    x-bind:aria-disabled="day.disabled"
                    x-bind:class="[
                        day.clashes ? 'bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-400' : (day.disabled ? 'text-zinc-300 dark:text-zinc-600' : (day.inMonth ? 'text-zinc-800 dark:text-white' : 'text-zinc-400 dark:text-zinc-500')),
                        day.disabled ? 'cursor-default' : 'cursor-pointer not-aria-pressed:hover:bg-zinc-100 dark:not-aria-pressed:hover:bg-white/10',
                    ]"
                    class="flex h-11 min-w-0 flex-col items-center justify-center rounded-lg px-0.5 text-sm focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-accent-content aria-[current=date]:font-semibold aria-pressed:bg-accent aria-pressed:font-semibold aria-pressed:text-accent-foreground"
                    data-test="calendar-dates-day"
                >
                    <span x-text="day.number"></span>
                    <span x-show="day.names" class="w-full truncate text-center text-[0.625rem] leading-3" x-text="day.names"></span>
                </button>
            </template>
        </div>
    </div>

    <div x-show="chosenDates.length > 0" class="space-y-2" data-test="calendar-dates-chosen">
        <flux:heading>{{ __('Upcoming dates') }} (<span x-text="chosenDates.length"></span>)</flux:heading>

        <div class="flex flex-wrap gap-1.5">
            <template x-for="iso in chosenDates" :key="iso">
                <flux:badge size="sm" color="blue">
                    <span class="tabular-nums" x-text="shortLabel(iso)"></span>
                    <flux:badge.close x-on:click="unmark(iso)" x-bind:aria-label="@js(__('Remove')) + ' ' + shortLabel(iso)" data-test="calendar-dates-unmark" />
                </flux:badge>
            </template>
        </div>
    </div>
</div>
