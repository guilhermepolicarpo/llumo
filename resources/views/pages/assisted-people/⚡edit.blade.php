<?php

use App\Actions\AssistedPeople\UpdateAssistedPerson;
use App\Concerns\InteractsWithAddressForm;
use App\Concerns\InteractsWithAssistedPersonForm;
use App\Models\AssistedPerson;
use App\Rules\AssistedPersonRules;
use App\Rules\Phone;
use App\Rules\PostalCode;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

new class extends Component
{
    use InteractsWithAddressForm, InteractsWithAssistedPersonForm;

    public AssistedPerson $assistedPerson;

    public function mount(AssistedPerson $assistedPerson): void
    {
        Gate::authorize('update', $assistedPerson);

        $this->assistedPerson = $assistedPerson;

        $this->name = $assistedPerson->name;
        $this->birthDate = $assistedPerson->birth_date?->format('Y-m-d') ?? '';
        $this->phone = Phone::format($assistedPerson->phone);
        $this->email = $assistedPerson->email ?? '';
        $this->receivesNotifications = $assistedPerson->receives_notifications;

        $this->postalCode = PostalCode::format($assistedPerson->postal_code);
        $this->street = $assistedPerson->street ?? '';
        $this->number = $assistedPerson->number ?? '';
        $this->complement = $assistedPerson->complement ?? '';
        $this->district = $assistedPerson->district ?? '';
        $this->city = $assistedPerson->city ?? '';
        $this->state = $assistedPerson->state?->value ?? '';
    }

    public function updateAssistedPerson(UpdateAssistedPerson $updateAssistedPerson): void
    {
        Gate::authorize('update', $this->assistedPerson);

        $validated = $this->validate(AssistedPersonRules::all());

        $updateAssistedPerson->handle($this->assistedPerson, $this->assistedPersonAttributes($validated));

        Flux::toast(variant: 'success', text: __('Assisted person updated.'));

        $this->redirect(route('assisted-people.show', ['assistedPerson' => $this->assistedPerson]), navigate: true);
    }

    public function render()
    {
        return $this->view()->title(__('Edit :name', ['name' => $this->assistedPerson->name]));
    }
}; ?>

<section class="w-full">
    <x-page-header :heading="__('Edit assisted person')" :subheading="__('Update this assisted person\'s details for this Spiritist Center')" :back-href="route('assisted-people.show', ['assistedPerson' => $assistedPerson])" :back-label="$assistedPerson->name" />

    <form wire:submit="updateAssistedPerson" class="max-w-xl space-y-6">
        <x-assisted-people.fields />

        <x-pages::address-form :states="$this->states" test-prefix="assisted-person" />

        <x-assisted-people.notifications-switch />

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('assisted-people.show', ['assistedPerson' => $assistedPerson])" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>

            <flux:button variant="primary" type="submit" data-test="assisted-person-save-button">
                {{ __('Save changes') }}
            </flux:button>
        </div>
    </form>
</section>
