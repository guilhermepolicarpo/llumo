<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AssistedPerson;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Http::preventStrayRequests();

    $this->user = User::factory()->create();
    $this->team = teamOwnedBy($this->user);

    $this->actingAs($this->user);
    $this->user->switchTeam($this->team);
});

test('a name differing only by a doubled letter or accents is flagged and nothing is created', function () {
    $existing = AssistedPerson::factory()->for($this->team)->create(['name' => 'Priscilla Hellen Aparecida Xavier Gonçalves']);
    Appointment::factory()->for($this->team)->for($existing)->create(['status' => AppointmentStatus::Completed]);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Priscila Hellen Aparecida Xavier Goncalves')
        ->call('createAssistedPerson')
        ->assertNoRedirect()
        ->assertSet('possibleDuplicates.0.id', $existing->id)
        ->assertSee('1 atendimento concluído')
        ->assertSee('Cadastrar mesmo assim');

    expect($this->team->assistedPeople()->count())->toBe(1);
});

test('a name a couple of typos apart is flagged', function () {
    AssistedPerson::factory()->for($this->team)->create(['name' => 'Henrique Xavier Sousa']);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Henrique Xavir Souza')
        ->call('createAssistedPerson')
        ->assertNotSet('possibleDuplicates', []);
});

test('titles and extra words do not hide a duplicate', function () {
    $existing = AssistedPerson::factory()->for($this->team)->create(['name' => 'Sr. Joaquin Toledo Marinho Jr.']);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Joaquim Tolledo Marinho')
        ->call('createAssistedPerson')
        ->assertSet('possibleDuplicates.0.id', $existing->id);
});

test('a shared surname alone is not flagged', function () {
    AssistedPerson::factory()->for($this->team)->create(['name' => 'Maria Toledo Marinho']);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Joaquim Toledo Marinho')
        ->call('createAssistedPerson')
        ->assertRedirectToRoute('assisted-people.index');
});

test('short names must match exactly to be flagged', function () {
    AssistedPerson::factory()->for($this->team)->create(['name' => 'Ana']);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Ani')
        ->call('createAssistedPerson')
        ->assertRedirectToRoute('assisted-people.index');
});

test('the same birth date and phone are flagged even under another name', function () {
    $existing = AssistedPerson::factory()->for($this->team)->create([
        'name' => 'Maria Aparecida',
        'birth_date' => '1992-01-30',
        'phone' => '34999632130',
    ]);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Cida Gonçalves')
        ->set('birthDate', '1992-01-30')
        ->set('phone', '(34) 99963-2130')
        ->call('createAssistedPerson')
        ->assertSet('possibleDuplicates.0.id', $existing->id);
});

test('a shared phone alone is not flagged', function () {
    AssistedPerson::factory()->for($this->team)->create(['name' => 'Maria Aparecida', 'phone' => '34999632130']);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'João Pedro')
        ->set('phone', '(34) 99963-2130')
        ->call('createAssistedPerson')
        ->assertRedirectToRoute('assisted-people.index');
});

test('creating anyway registers the person after the warning', function () {
    AssistedPerson::factory()->for($this->team)->create(['name' => 'Maria Silva']);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->call('createAssistedPerson')
        ->assertNoRedirect()
        ->call('createAssistedPerson', true)
        ->assertRedirectToRoute('assisted-people.index');

    expect($this->team->assistedPeople()->where('name', 'Maria Silva')->count())->toBe(2);
});

test('creating anyway checks again when the details changed after the warning', function () {
    AssistedPerson::factory()->for($this->team)->create(['name' => 'Maria Silva']);
    $other = AssistedPerson::factory()->for($this->team)->create(['name' => 'Joana Pereira Souza']);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->call('createAssistedPerson')
        ->set('name', 'Joana Pereira Sousa')
        ->call('createAssistedPerson', true)
        ->assertNoRedirect()
        ->assertSet('possibleDuplicates.0.id', $other->id);
});

test('deleted people and other teams are not flagged', function () {
    AssistedPerson::factory()->for($this->team)->create(['name' => 'Maria Silva'])->delete();
    AssistedPerson::factory()->for(Team::factory())->create(['name' => 'Maria Silva']);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->call('createAssistedPerson')
        ->assertRedirectToRoute('assisted-people.index');
});

test('the appointment form offers the existing person instead of creating a duplicate', function () {
    $existing = AssistedPerson::factory()->for($this->team)->create(['name' => 'Priscilla Xavier Gonçalves']);

    Livewire::test('appointments.create-assisted-person-modal')
        ->call('openCreateAssistedPerson', 'Priscila Xavier Gonçalves')
        ->call('createAssistedPerson')
        ->assertNotDispatched('assisted-person-created')
        ->assertSeeHtml("assistedPersonId: {$existing->id}")
        ->assertSee('Usar este assistido');

    expect($this->team->assistedPeople()->count())->toBe(1);
});
