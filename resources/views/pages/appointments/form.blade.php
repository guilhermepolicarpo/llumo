@props(['appointmentTypes', 'weekdayRestrictedTypes', 'dayOccupancy', 'dayBlock', 'modes', 'selectedAssistedPerson', 'assistedPersonSearch', 'assistedPersonSuggestions'])

<flux:fieldset>
    <div class="grid gap-6 sm:grid-cols-2">
        <flux:field>
            <flux:label>{{ __('Appointment type') }}</flux:label>

            <div x-data="{ names: @js($appointmentTypes->mapWithKeys(fn ($appointmentType) => [(string) $appointmentType->id => $appointmentType->name])) }">
                <flux:dropdown position="bottom" align="start" class="w-full">
                    <button
                        type="button"
                        @class([
                            'flex h-10 w-full items-center rounded-lg border bg-white ps-3 pe-3 text-start text-base shadow-xs sm:text-sm dark:bg-white/10',
                            'border-red-500' => $errors->has('appointmentTypeId'),
                            'border-zinc-200 border-b-zinc-300/80 dark:border-white/10' => ! $errors->has('appointmentTypeId'),
                        ])
                        data-picker-trigger
                        data-test="appointment-type-select"
                    >
                        <span
                            class="truncate"
                            x-bind:class="names[$wire.appointmentTypeId] ? 'text-zinc-700 dark:text-zinc-300' : 'text-zinc-400'"
                            x-text="names[$wire.appointmentTypeId] ?? @js(__('Select a type...'))"
                        ></span>
                        <flux:icon name="chevron-up-down" variant="mini" class="ms-auto size-4 text-zinc-400" />
                    </button>

                    <flux:menu class="min-w-(--button-width) sm:min-w-64">
                        <flux:menu.radio.group wire:model.live="appointmentTypeId">
                            @foreach ($appointmentTypes as $appointmentType)
                                <flux:menu.radio :value="(string) $appointmentType->id" wire:key="appointment-type-{{ $appointmentType->id }}">{{ $appointmentType->name }}</flux:menu.radio>
                            @endforeach
                        </flux:menu.radio.group>

                        @if ($appointmentTypes->isNotEmpty())
                            <flux:menu.separator />
                        @endif

                        <flux:menu.item
                            icon="plus"
                            x-on:click="$flux.modal('create-appointment-type').show()"
                            data-test="appointment-new-type-button"
                        >
                            {{ __('New appointment type') }}
                        </flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </div>

            <flux:error name="appointmentTypeId" />
        </flux:field>

        {{-- The weekday is checked in the browser so its warning shows right away; it only warns, the date can still be saved. Only the day's occupancy, which the browser does not have, comes from the server. --}}
        <div
            class="space-y-2"
            x-data="{
                restrictedTypes: @js($weekdayRestrictedTypes),
                get restrictedType() {
                    return this.restrictedTypes[$wire.appointmentTypeId] ?? null;
                },
                get isOffered() {
                    if (! this.restrictedType || ! /^\d{4}-\d{2}-\d{2}$/.test($wire.scheduledOn)) {
                        return true;
                    }

                    const [year, month, day] = $wire.scheduledOn.split('-').map(Number);

                    return this.restrictedType.weekdays.includes(new Date(year, month - 1, day).getDay() || 7);
                },
            }"
        >
            <x-date-input wire:model.live="scheduledOn" :label="__('Date')" :min="today()->toDateString()" required data-test="appointment-scheduled-on-input" />

            @if ($dayBlock)
                <x-pages::appointments.day-blocked :block="$dayBlock" test-prefix="appointment-scheduled-day">
                    <x-slot:dates>
                        @foreach ($dayBlock['dates'] as $date)
                            <flux:button size="xs" x-on:click="$wire.set('scheduledOn', {{ Js::from($date) }})" data-test="appointment-calendar-date">
                                {{ App\Enums\Weekday::of(Date::parse($date))->shortLabel() }}, {{ Date::parse($date)->format('d/m') }}
                            </flux:button>
                        @endforeach
                    </x-slot:dates>
                </x-pages::appointments.day-blocked>
            @endif

            <template x-if="restrictedType && isOffered">
                <flux:text class="text-sm" x-text="restrictedType.hint" data-test="appointment-scheduled-on-weekdays-hint" />
            </template>

            <template x-if="restrictedType && ! isOffered">
                <flux:callout variant="warning" icon="exclamation-triangle" icon:variant="outline" data-test="appointment-scheduled-on-not-offered">
                    <flux:callout.heading x-text="restrictedType.warning" />
                </flux:callout>
            </template>

            @if ($dayOccupancy)
                <div x-show="isOffered">
                    <x-pages::appointments.day-occupancy :occupancy="$dayOccupancy" test-prefix="appointment-scheduled-day" />
                </div>
            @endif
        </div>
    </div>

    <div class="mt-6">
        <flux:radio.group wire:model="mode" :label="__('Mode')" variant="segmented" data-test="appointment-mode-radio">
            @foreach ($modes as $modeOption)
                <flux:radio :value="$modeOption['value']" :label="$modeOption['label']" />
            @endforeach
        </flux:radio.group>
    </div>

    {{-- Shown in the browser as soon as the mode changes, as the mode is only sent to the server on save. --}}
    <div class="mt-6" x-show="$wire.mode === @js(\App\Enums\AppointmentMode::Remote->value)" x-cloak>
        <flux:field>
            <flux:label>{{ __('Reason for seeking care') }}</flux:label>

            <flux:description>{{ __('Describe in detail what led the assisted person to seek care: their need, symptoms or situation. This is how the team will know why the remote treatment was requested.') }}</flux:description>

            <flux:textarea wire:model="reason" rows="auto" data-test="appointment-reason-input" />

            <flux:error name="reason" />
        </flux:field>
    </div>

    <x-assisted-person-combobox
        class="mt-6"
        :selected="$selectedAssistedPerson"
        :search="$assistedPersonSearch"
        :suggestions="$assistedPersonSuggestions"
        test-prefix="appointment"
    />

    <div class="mt-6">
        <flux:textarea wire:model="notes" :label="__('Notes')" rows="auto" data-test="appointment-notes-input" />
    </div>
</flux:fieldset>
