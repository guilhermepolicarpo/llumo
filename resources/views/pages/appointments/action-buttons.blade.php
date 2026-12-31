{{-- editAs places the Edit entry: 'menu' (dropdown item), 'button' (visible button), or null (hidden). --}}
{{-- menuFirst places the dropdown before the buttons; menuApart also pushes it to the opposite edge of the row. --}}
{{-- emphasizeMain paints the next-step button (attend, receive, start, complete) as primary; the attend button is always primary. --}}
{{-- listParameters tells the edit and attend pages which list to go back to, such as the pending one. --}}
@props(['appointment', 'listParameters' => [], 'size' => 'base', 'editAs' => 'menu', 'menuFirst' => false, 'menuApart' => false,'emphasizeMain' => false])

@use('App\Enums\AppointmentAction')

@php
    $availableActions = collect(AppointmentAction::availableFor($appointment, auth()->user()));
    [$primaryActions, $secondaryActions] = $availableActions->partition(fn (AppointmentAction $action) => $action->isPrimary());
    $startsAttendance = $availableActions->contains(AppointmentAction::Start);
    $isEditable = $appointment->status->isEditable();
    $isPrintable = $appointment->hasPrintableAttendanceSheet();
    $hasMenu = $secondaryActions->isNotEmpty() || $isEditable || $isPrintable;
    $usesRecord = $appointment->usesRecord();

    if ($usesRecord) {
        $primaryActions = $primaryActions->reject(fn (AppointmentAction $action) => in_array($action, [AppointmentAction::Start, AppointmentAction::Complete], true));
    }

    $isAttendable = $usesRecord && $appointment->isAttendableBy(auth()->user());
    $mainVariant = $emphasizeMain ? 'primary' : 'outline';
@endphp

@if ($isAttendable || $primaryActions->isNotEmpty() || $hasMenu)
<div {{ $attributes->class('flex items-center justify-end gap-2') }}>
    @if ($isEditable && $editAs === 'button')
        <flux:button
            :size="$size"
            icon="pencil"
            icon:variant="outline"
            :href="route('appointments.edit', ['appointment' => $appointment, ...$listParameters])"
            wire:navigate
            data-test="appointment-edit-button"
            >
            {{ __('Edit') }}
        </flux:button>
    @endif

    @if ($isAttendable)
        <flux:button
            :variant="$startsAttendance ? 'primary' : $mainVariant"
            :size="$size"
            :icon="$startsAttendance ? 'play' : 'clipboard-document-list'"
            icon:variant="outline"
            :href="route('appointments.attend', ['appointment' => $appointment, ...$listParameters])"
            wire:navigate
            data-test="appointment-attend-button"
            >
            {{ $startsAttendance ? AppointmentAction::Start->label() : __('Continue') }}
        </flux:button>
    @endif

    @foreach ($primaryActions as $action)
        <flux:button
            :variant="$action === AppointmentAction::Start ? 'primary' : $mainVariant"
            :size="$size"
            :icon="$action->icon()"
            icon:variant="outline"
            wire:click="perform({{ $appointment->id }}, '{{ $action->value }}')"
            wire:loading.attr="disabled"
            data-test="appointment-action-{{ $action->value }}"
            >
            {{ $action->label() }}
        </flux:button>
    @endforeach

    @if ($hasMenu)
        <flux:dropdown position="bottom" align="end" @class(['order-first' => $menuFirst, 'me-auto' => $menuApart])>
            <flux:button variant="ghost" :size="$size" icon="ellipsis-horizontal" icon:variant="outline" :aria-label="__('More actions')" data-test="appointment-actions-trigger" />
            <flux:menu>
                @if ($isPrintable)
                    <flux:menu.item
                        as="a"
                        href="{{ route('appointments.attendance-sheet', ['appointment' => $appointment]) }}"
                        target="_blank"
                        icon="printer"
                        icon:variant="outline"
                        data-test="appointment-print-sheet-menu-item"
                        >
                        {{ __('Print attendance sheet') }}
                    </flux:menu.item>

                    @if ($secondaryActions->isNotEmpty())
                        <flux:menu.separator />
                    @endif
                @endif

                <x-pages::appointments.action-menu-items :appointment="$appointment" :actions="$secondaryActions" />

                @if ($isEditable)
                    @if ($secondaryActions->isNotEmpty())
                        <flux:menu.separator />
                    @endif

                    @if ($editAs === 'menu')
                        <flux:menu.item as="a" href="{{ route('appointments.edit', ['appointment' => $appointment, ...$listParameters]) }}" wire:navigate icon="pencil" icon:variant="outline" data-test="appointment-edit-menu-item">
                            {{ __('Edit') }}
                        </flux:menu.item>
                    @endif

                    <flux:menu.item
                        variant="danger"
                        icon="trash"
                        icon:variant="outline"
                        wire:click="$dispatch('confirm-delete-appointment', { appointmentId: {{ $appointment->id }}, appointmentDescription: @js($appointment->description) })"
                        data-test="appointment-delete-menu-item"
                        >
                        {{ __('Delete') }}
                    </flux:menu.item>
                @endif
            </flux:menu>
        </flux:dropdown>
    @endif
</div>
@endif
