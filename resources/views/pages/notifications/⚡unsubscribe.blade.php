<?php

use App\Actions\AssistedPeople\UnsubscribeFromNotifications;
use App\Models\AssistedPerson;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Reached from the signed link in a notification. Opening the link changes nothing, since mail scanners open every
 * link in a message; the assisted person stops receiving notifications only by pressing the button.
 */
new #[Layout('layouts::auth')] class extends Component {
    public AssistedPerson $assistedPerson;

    public function unsubscribe(UnsubscribeFromNotifications $unsubscribeFromNotifications): void
    {
        $unsubscribeFromNotifications->handle($this->assistedPerson);
    }

    public function render()
    {
        return $this->view()->title(__('Stop receiving notifications'));
    }
}; ?>

<div class="flex flex-col gap-6">
    @if ($assistedPerson->receives_notifications)
        <x-auth-header
            :title="__('Stop receiving notifications')"
            :description="__('The :teamName Spiritist Center will no longer send you messages about your appointments.', ['teamName' => $assistedPerson->team->name])"
        />

        <flux:button variant="primary" wire:click="unsubscribe" class="w-full" data-test="unsubscribe-button">
            {{ __('Stop receiving notifications') }}
        </flux:button>
    @else
        <x-auth-header
            :title="__('You will no longer receive notifications')"
            :description="__('If you want to receive them again, ask the :teamName Spiritist Center.', ['teamName' => $assistedPerson->team->name])"
        />
    @endif
</div>
