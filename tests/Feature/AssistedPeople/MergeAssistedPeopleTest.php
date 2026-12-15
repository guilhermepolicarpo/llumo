<?php

use App\Enums\AppointmentStatus;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\AssistedPerson;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookLoan;
use App\Models\Team;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('admins merge a duplicate, moving its appointments and loans and deleting it', function () {
    Notification::fake();

    [, $team] = actingAsTeamMember(TeamRole::Admin);

    $kept = AssistedPerson::factory()->for($team)->create(['name' => 'Priscilla Xavier']);
    $duplicate = AssistedPerson::factory()->for($team)->create(['name' => 'Priscila Xavier']);

    $keptAppointment = Appointment::factory()->for($team)->for($kept)->create(['status' => AppointmentStatus::Completed]);
    $movedAppointment = Appointment::factory()->for($team)->for($duplicate)->create(['scheduled_on' => today()->toDateString()]);
    $copy = BookCopy::factory()->for(Book::factory()->for($team))->create();
    $loan = BookLoan::factory()->for($copy, 'copy')->for($duplicate)->create();

    Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->call('selectAssistedPerson', $duplicate->id)
        ->call('mergeAssistedPeople')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('assisted-people.show', ['assistedPerson' => $kept]);

    expect($kept->appointments()->pluck('id')->sort()->values()->all())->toBe([$keptAppointment->id, $movedAppointment->id])
        ->and($loan->fresh()->assisted_person_id)->toBe($kept->id)
        ->and($duplicate->fresh()->trashed())->toBeTrue();

    Notification::assertNothingSent();
});

test('merging fills only the details the kept registration lacks', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $kept = AssistedPerson::factory()->for($team)->create([
        'phone' => '34999632130',
        'email' => null,
        'birth_date' => null,
        'street' => null, 'number' => null, 'district' => null, 'city' => null, 'state' => null, 'postal_code' => null, 'complement' => null,
    ]);
    $duplicate = AssistedPerson::factory()->for($team)->create([
        'phone' => '34988887777',
        'email' => 'priscila@example.com',
        'birth_date' => '1992-01-30',
        'street' => 'Rua Alfredo de Paula',
        'number' => '4',
        'city' => 'Campo Florido',
        'state' => 'MG',
    ]);

    Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->call('selectAssistedPerson', $duplicate->id)
        ->call('mergeAssistedPeople')
        ->assertHasNoErrors();

    expect($kept->fresh())
        ->phone->toBe('34999632130')
        ->email->toBe('priscila@example.com')
        ->birth_date->toDateString()->toBe('1992-01-30')
        ->street->toBe('Rua Alfredo de Paula')
        ->city->toBe('Campo Florido');
});

test('the kept address is never mixed with the duplicate one', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $kept = AssistedPerson::factory()->for($team)->create(['street' => 'Rua José Reis', 'number' => '91', 'complement' => null]);
    $duplicate = AssistedPerson::factory()->for($team)->create(['street' => 'Rua Alfredo de Paula', 'number' => '4', 'complement' => 'Casa 2']);

    Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->call('selectAssistedPerson', $duplicate->id)
        ->call('mergeAssistedPeople');

    expect($kept->fresh())
        ->street->toBe('Rua José Reis')
        ->complement->toBeNull();
});

test('a same-day appointment of the same type on both registrations stops the merge', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $kept = AssistedPerson::factory()->for($team)->create();
    $duplicate = AssistedPerson::factory()->for($team)->create();
    $type = AppointmentType::factory()->for($team)->create();

    Appointment::factory()->for($team)->for($kept)->for($type)->create(['scheduled_on' => '2026-12-14']);
    $conflicting = Appointment::factory()->for($team)->for($duplicate)->for($type)->create(['scheduled_on' => '2026-12-14']);

    Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->call('selectAssistedPerson', $duplicate->id)
        ->call('mergeAssistedPeople')
        ->assertHasErrors(['assistedPersonId' => 'Os dois cadastros têm um agendamento do mesmo tipo em 14/12/2026. Cancele um deles antes de unificar.']);

    expect($conflicting->fresh()->assisted_person_id)->toBe($duplicate->id)
        ->and($duplicate->fresh()->trashed())->toBeFalse();
});

test('a canceled same-day appointment does not stop the merge', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $kept = AssistedPerson::factory()->for($team)->create();
    $duplicate = AssistedPerson::factory()->for($team)->create();
    $type = AppointmentType::factory()->for($team)->create();

    Appointment::factory()->for($team)->for($kept)->for($type)->create(['scheduled_on' => '2026-12-14']);
    Appointment::factory()->for($team)->for($duplicate)->for($type)->create(['scheduled_on' => '2026-12-14', 'status' => AppointmentStatus::Canceled]);

    Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->call('selectAssistedPerson', $duplicate->id)
        ->call('mergeAssistedPeople')
        ->assertHasNoErrors();

    expect($duplicate->fresh()->trashed())->toBeTrue();
});

test('members cannot merge registrations nor see the action', function () {
    [, $team] = actingAsTeamMember(TeamRole::Member);

    $kept = AssistedPerson::factory()->for($team)->create();
    $duplicate = AssistedPerson::factory()->for($team)->create();

    Livewire::test('pages::assisted-people.show', ['assistedPerson' => $kept])
        ->assertDontSeeHtml('data-test="assisted-person-history-merge-button"');

    Livewire::test('pages::assisted-people.index')
        ->assertDontSeeHtml('data-test="assisted-person-merge-menu-item"');

    Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->call('selectAssistedPerson', $duplicate->id)
        ->call('mergeAssistedPeople')
        ->assertForbidden();

    expect($duplicate->fresh()->trashed())->toBeFalse();
});

test('admins see the merge action on the history and in the list', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);

    $kept = AssistedPerson::factory()->for($team)->create();

    Livewire::test('pages::assisted-people.show', ['assistedPerson' => $kept])
        ->assertSeeHtml('data-test="assisted-person-history-merge-button"');

    Livewire::test('pages::assisted-people.index')
        ->assertSeeHtml('data-test="assisted-person-merge-menu-item"');
});

test('another team registration cannot be merged in', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $kept = AssistedPerson::factory()->for($team)->create();
    $outsider = AssistedPerson::factory()->for(Team::factory())->create();

    Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->set('assistedPersonId', $outsider->id)
        ->call('mergeAssistedPeople')
        ->assertNotFound();

    expect($outsider->fresh()->trashed())->toBeFalse();
});

test('the kept registration is not offered as its own duplicate', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $kept = AssistedPerson::factory()->for($team)->create(['name' => 'Priscilla Xavier']);
    $duplicate = AssistedPerson::factory()->for($team)->create(['name' => 'Priscila Xavier']);

    $suggestions = Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->set('assistedPersonSearch', 'Xavier')
        ->instance()->assistedPersonSuggestions;

    expect($suggestions->pluck('id')->all())->toBe([$duplicate->id]);
});

test('the merge modal opened from the list merges into the row it was opened for', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);

    $kept = AssistedPerson::factory()->for($team)->create(['name' => 'Priscilla Xavier']);
    $duplicate = AssistedPerson::factory()->for($team)->create(['name' => 'Priscila Xavier']);
    $appointment = Appointment::factory()->for($team)->for($duplicate)->create();

    Livewire::test('assisted-people.merge-assisted-person-modal')
        ->set('keptAssistedPersonId', $kept->id)
        ->call('selectAssistedPerson', $duplicate->id)
        ->call('mergeAssistedPeople')
        ->assertRedirectToRoute('assisted-people.show', ['assistedPerson' => $kept]);

    expect($appointment->fresh()->assisted_person_id)->toBe($kept->id)
        ->and($duplicate->fresh()->trashed())->toBeTrue();
});

test('a kept registration of another team set in the browser is refused', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $outsider = AssistedPerson::factory()->for(Team::factory())->create();
    $duplicate = AssistedPerson::factory()->for($team)->create();

    Livewire::test('assisted-people.merge-assisted-person-modal')
        ->set('keptAssistedPersonId', $outsider->id)
        ->call('selectAssistedPerson', $duplicate->id)
        ->call('mergeAssistedPeople')
        ->assertNotFound();

    expect($duplicate->fresh()->trashed())->toBeFalse();
});

test('merging without choosing the duplicate registration asks for it', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $kept = AssistedPerson::factory()->for($team)->create();

    Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->call('mergeAssistedPeople')
        ->assertHasErrors(['assistedPersonId' => 'required']);

    expect($kept->fresh()->trashed())->toBeFalse();
});

test('closing the merge window clears the chosen duplicate, the search and the errors', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $kept = AssistedPerson::factory()->for($team)->create();
    $duplicate = AssistedPerson::factory()->for($team)->create();
    $type = AppointmentType::factory()->for($team)->create();

    Appointment::factory()->for($team)->for($kept)->for($type)->create(['scheduled_on' => '2026-12-14']);
    Appointment::factory()->for($team)->for($duplicate)->for($type)->create(['scheduled_on' => '2026-12-14']);

    Livewire::test('assisted-people.merge-assisted-person-modal', ['keptAssistedPersonId' => $kept->id])
        ->set('assistedPersonSearch', 'Maria')
        ->call('selectAssistedPerson', $duplicate->id)
        ->call('mergeAssistedPeople')
        ->assertHasErrors('assistedPersonId')
        ->call('resetMergeForm')
        ->assertHasNoErrors()
        ->assertSet('assistedPersonId', null)
        ->assertSet('assistedPersonSearch', '')
        ->assertSet('keptAssistedPersonId', $kept->id);
});
