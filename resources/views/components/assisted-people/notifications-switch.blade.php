{{-- The assisted person's notification opt-in, placed after the address so it closes the form. --}}
<div class="pt-2">
    <flux:switch
        wire:model="receivesNotifications"
        :label="__('Receive notifications')"
        :description="__('Appointment confirmations, changes and cancellations are sent to the email provided.')"
        align="left"
        data-test="assisted-person-receives-notifications-switch"
    />
</div>
