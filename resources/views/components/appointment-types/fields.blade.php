{{-- The appointment type form fields, bound to the AppointmentTypeForm in the component's $form property. --}}
<flux:input wire:model="form.name" :label="__('Name')" :placeholder="__('E.g. Fraternal assistance')" required autofocus data-test="appointment-type-name-input" />

<flux:input
    type="number"
    min="1"
    max="999"
    :label="__('Daily appointment limit')"
    :placeholder="__('E.g. 20')"
    :description:trailing="__('Leave blank for no limit.')"
    wire:model="form.dailyLimit"
    data-test="appointment-type-daily-limit-input"
/>

<flux:radio.group wire:model="form.schedule" variant="segmented" :label="__('When it takes place')" data-test="appointment-type-schedule-radio">
    @foreach (\App\Enums\AppointmentTypeSchedule::options() as $scheduleOption)
        <flux:radio :value="$scheduleOption['value']" :label="$scheduleOption['label']" data-test="appointment-type-schedule-{{ $scheduleOption['value'] }}" />
    @endforeach
</flux:radio.group>

{{-- The fields of each schedule are shown and hidden in the browser as it is chosen, without a request. --}}
<div x-show="$wire.form.schedule === 'weekdays'">
    <flux:checkbox.group
        wire:model="form.weekdays"
        variant="pills"
        :label="__('Days it takes place')"
        :description="__('A warning is shown when an appointment of this type falls on another day.')"
        data-test="appointment-type-weekdays-checkbox-group"
    >
        @foreach (\App\Enums\Weekday::options() as $weekdayOption)
            <flux:checkbox :value="$weekdayOption['value']" :label="$weekdayOption['label']" data-test="appointment-type-weekday-{{ $weekdayOption['value'] }}" />
        @endforeach
    </flux:checkbox.group>
</div>

<div x-show="$wire.form.schedule === 'calendar'" class="space-y-6">
    <flux:text data-test="appointment-type-calendar-hint">{{ __('This type can only be scheduled on the dates set in the appointment calendar, in the center settings.') }}</flux:text>

    <flux:switch
        wire:model="form.exclusiveDay"
        :label="__('Exclusive day')"
        :description="__('On the dates of this type, no other type with a record can be scheduled. Types without a record still can.')"
        align="left"
        data-test="appointment-type-exclusive-day-switch"
    />
</div>

{{-- Each chosen weekday gets its time, and so does any weekday a calendar date may fall on. --}}
<flux:field x-show="$wire.form.schedule === 'calendar' || ($wire.form.schedule === 'weekdays' && $wire.form.weekdays.length > 0)" data-test="appointment-type-weekday-times">
    <flux:label :badge="__('Optional')">{{ __('Time') }}</flux:label>
    <flux:description>{{ __('The time the assisted person must be at the center on each day.') }}</flux:description>

    <div class="grid grid-cols-2 gap-3">
        @foreach (\App\Enums\Weekday::options() as $weekdayOption)
            <div x-show="$wire.form.schedule === 'calendar' || $wire.form.weekdays.includes(@js($weekdayOption['value']))">
                <flux:input.group>
                    <flux:input.group.prefix class="w-14 justify-center">{{ $weekdayOption['label'] }}</flux:input.group.prefix>
                    <flux:input
                        type="time"
                        wire:model="form.weekdayTimes.{{ $weekdayOption['value'] }}"
                        :aria-label="$weekdayOption['label']"
                        data-test="appointment-type-weekday-time-{{ $weekdayOption['value'] }}"
                    />
                </flux:input.group>
            </div>
        @endforeach
    </div>

    <flux:error name="form.weekdayTimes.*" />
</flux:field>

<flux:switch
    wire:model="form.requiresRecord"
    :label="__('Fill in a record during the appointment')"
    :description="__('Opens the appointment record screen when the assisted person is attended.')"
    align="left"
    data-test="appointment-type-requires-record-switch"
/>
