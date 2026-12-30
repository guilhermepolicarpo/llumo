{{--
    The submit button of the assisted person create forms: it registers, or, while possible duplicates are shown,
    creates anyway, which skips the duplicate check that found them.
--}}
@props(['duplicates' => []])

@if ($duplicates)
    <flux:button variant="primary" wire:click="createAssistedPerson(true)" wire:loading.attr="disabled" data-test="assisted-person-create-anyway-button">
        {{ __('Create anyway') }}
    </flux:button>
@else
    <flux:button variant="primary" type="submit" wire:loading.attr="disabled" data-test="assisted-person-save-button">
        {{ __('Register assisted person') }}
    </flux:button>
@endif
