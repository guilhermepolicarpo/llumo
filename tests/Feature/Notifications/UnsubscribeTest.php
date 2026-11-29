<?php

use App\Models\AssistedPerson;
use Livewire\Livewire;

test('opening the unsubscribe link changes nothing until the button is pressed', function () {
    $assistedPerson = AssistedPerson::factory()->withEmail()->create();

    $this->get($assistedPerson->notificationsUnsubscribeUrl())
        ->assertOk()
        ->assertSee($assistedPerson->team->name);

    expect($assistedPerson->fresh()->receives_notifications)->toBeTrue();

    Livewire::test('pages::notifications.unsubscribe', ['assistedPerson' => $assistedPerson])
        ->call('unsubscribe')
        ->assertDontSee(__('Stop receiving notifications'));

    expect($assistedPerson->fresh()->receives_notifications)->toBeFalse();
});

test('an unsigned or tampered unsubscribe link is refused', function (string $method) {
    $assistedPerson = AssistedPerson::factory()->withEmail()->create();
    $other = AssistedPerson::factory()->withEmail()->create();
    $tampered = str_replace("/{$assistedPerson->id}?", "/{$other->id}?", $assistedPerson->notificationsUnsubscribeUrl());

    $this->call($method, route('notifications.unsubscribe', $assistedPerson))->assertForbidden();
    $this->call($method, $tampered)->assertForbidden();

    expect($other->fresh()->receives_notifications)->toBeTrue();
})->with(['GET', 'POST']);

test('the one-click unsubscribe from a mail client works without a login or CSRF token', function () {
    $assistedPerson = AssistedPerson::factory()->withEmail()->create();

    $this->post($assistedPerson->notificationsUnsubscribeUrl(), ['List-Unsubscribe' => 'One-Click'])->assertOk();

    expect($assistedPerson->fresh()->receives_notifications)->toBeFalse();
});
