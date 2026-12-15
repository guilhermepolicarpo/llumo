<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AssistedPerson;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Http::preventStrayRequests();
});

test('members can create an assisted person with only a name', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->call('createAssistedPerson')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('assisted-people.index');

    $this->assertDatabaseHas('assisted_people', [
        'team_id' => $team->id,
        'name' => 'Maria Silva',
        'phone' => null,
        'email' => null,
    ]);

    expect($team->assistedPeople()->first()->birth_date)->toBeNull();
});

test('members can create an assisted person with the full profile', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->set('birthDate', '1990-05-20')
        ->set('phone', '(11) 98765-4321')
        ->set('email', 'maria@example.com')
        ->set('postalCode', '01310-100')
        ->set('street', 'Avenida Paulista')
        ->set('number', '1578')
        ->set('complement', 'Sala 12')
        ->set('district', 'Bela Vista')
        ->set('city', 'São Paulo')
        ->set('state', 'SP')
        ->call('createAssistedPerson')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('assisted_people', [
        'team_id' => $team->id,
        'name' => 'Maria Silva',
        'phone' => '11987654321',
        'email' => 'maria@example.com',
        'postal_code' => '01310100',
        'street' => 'Avenida Paulista',
        'number' => '1578',
        'complement' => 'Sala 12',
        'district' => 'Bela Vista',
        'city' => 'São Paulo',
        'state' => 'SP',
    ]);

    expect($team->assistedPeople()->first()->birth_date->toDateString())->toBe('1990-05-20');
});

test('the name is required', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->set('name', '')
        ->call('createAssistedPerson')
        ->assertHasErrors(['name' => 'required']);
});

test('the phone must be a valid brazilian phone number', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->set('phone', '123')
        ->call('createAssistedPerson')
        ->assertHasErrors('phone');
});

test('the email must be a valid email address', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->set('email', 'not-an-email')
        ->call('createAssistedPerson')
        ->assertHasErrors('email');
});

test('the postal code must be a valid brazilian postal code', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->set('postalCode', '123')
        ->call('createAssistedPerson')
        ->assertHasErrors('postalCode');
});

test('the birth date cannot be in the future', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->set('birthDate', now()->addDay()->toDateString())
        ->call('createAssistedPerson')
        ->assertHasErrors('birthDate');
});

test('blank optional fields pass validation', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'Maria Silva')
        ->set('birthDate', '')
        ->set('phone', '')
        ->set('email', '')
        ->set('postalCode', '')
        ->call('createAssistedPerson')
        ->assertHasNoErrors();
});

test('non members cannot view or create assisted people', function (string $routeName) {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $team = teamOwnedBy($owner);

    $this->actingAs($outsider)
        ->get(route($routeName, ['current_team' => $team->slug]))
        ->assertForbidden();
})->with([
    'index' => 'assisted-people.index',
    'create' => 'assisted-people.create',
]);

test('the edit form is pre-filled with the assisted person data', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $assistedPerson = $team->assistedPeople()->create([
        'name' => 'Maria Silva',
        'birth_date' => '1990-05-20',
        'phone' => '11987654321',
        'email' => 'maria@example.com',
        'postal_code' => '01310100',
        'street' => 'Avenida Paulista',
        'number' => '1578',
        'complement' => 'Sala 12',
        'district' => 'Bela Vista',
        'city' => 'São Paulo',
        'state' => 'SP',
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.edit', ['assistedPerson' => $assistedPerson])
        ->assertSet('name', 'Maria Silva')
        ->assertSet('birthDate', '1990-05-20')
        ->assertSet('phone', '(11) 98765-4321')
        ->assertSet('email', 'maria@example.com')
        ->assertSet('postalCode', '01310-100')
        ->assertSet('street', 'Avenida Paulista')
        ->assertSet('number', '1578')
        ->assertSet('complement', 'Sala 12')
        ->assertSet('district', 'Bela Vista')
        ->assertSet('city', 'São Paulo')
        ->assertSet('state', 'SP');
});

test('members can update an assisted person', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $assistedPerson = $team->assistedPeople()->create(['name' => 'Maria Silva']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.edit', ['assistedPerson' => $assistedPerson])
        ->set('name', 'Maria Santos')
        ->set('phone', '(11) 98765-4321')
        ->set('email', 'maria.santos@example.com')
        ->call('updateAssistedPerson')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('assisted-people.show', ['assistedPerson' => $assistedPerson]);

    $this->assertDatabaseHas('assisted_people', [
        'id' => $assistedPerson->id,
        'name' => 'Maria Santos',
        'phone' => '11987654321',
        'email' => 'maria.santos@example.com',
    ]);
});

test('clearing an optional field on update sets it to null', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $assistedPerson = $team->assistedPeople()->create(['name' => 'Maria Silva', 'phone' => '11987654321']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.edit', ['assistedPerson' => $assistedPerson])
        ->set('phone', '')
        ->call('updateAssistedPerson')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('assisted_people', [
        'id' => $assistedPerson->id,
        'phone' => null,
    ]);
});

test('the name is required when updating an assisted person', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $assistedPerson = $team->assistedPeople()->create(['name' => 'Maria Silva']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.edit', ['assistedPerson' => $assistedPerson])
        ->set('name', '')
        ->call('updateAssistedPerson')
        ->assertHasErrors(['name' => 'required']);
});

test('non members cannot view or update another team assisted person', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $team = teamOwnedBy($owner);

    $assistedPerson = $team->assistedPeople()->create(['name' => 'Maria Silva']);

    $this->actingAs($outsider)
        ->get(route('assisted-people.edit', ['current_team' => $team->slug, 'assistedPerson' => $assistedPerson]))
        ->assertForbidden();
});

test('an assisted person cannot be opened under another team the user belongs to', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $otherTeam = teamOwnedBy($user);

    $assistedPerson = $team->assistedPeople()->create(['name' => 'Maria Silva']);

    $this->actingAs($user)
        ->get(route('assisted-people.edit', ['current_team' => $otherTeam, 'assistedPerson' => $assistedPerson]))
        ->assertNotFound();
});

test('the index lists the team assisted people ordered by name', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $team->assistedPeople()->create(['name' => 'Zeca']);
    $team->assistedPeople()->create(['name' => 'Ana']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->assertSeeInOrder(['Ana', 'Zeca']);
});

test('the index paginates the team assisted people 5 per page by default', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    AssistedPerson::factory()->for($team)->count(6)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::assisted-people.index');

    expect($component->get('assistedPeople')->total())->toBe(6)
        ->and($component->get('assistedPeople')->perPage())->toBe(5)
        ->and($component->get('assistedPeople')->count())->toBe(5);

    $component->call('nextPage')
        ->assertSet('paginators.page', 2);

    expect($component->get('assistedPeople')->count())->toBe(1);
});

test('the index lets the user choose how many assisted people to show per page', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    AssistedPerson::factory()->for($team)->count(26)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::assisted-people.index')
        ->call('nextPage')
        ->set('perPage', 25)
        ->assertSet('paginators.page', 1);

    expect($component->get('assistedPeople')->perPage())->toBe(25)
        ->and($component->get('assistedPeople')->count())->toBe(25);
});

test('an unsupported per page value falls back to the default', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::assisted-people.index')
        ->set('perPage', 10000);

    expect($component->get('assistedPeople')->perPage())->toBe(5);
});

test('the chosen per page value is remembered across visits', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->set('perPage', 25);

    Livewire::test('pages::assisted-people.index')
        ->assertSet('perPage', 25);
});

test('the index can be filtered by partial, case-insensitive name', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $team->assistedPeople()->create(['name' => 'Maria Silva']);
    $team->assistedPeople()->create(['name' => 'João Souza']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->set('search', 'MARIA')
        ->assertSee('Maria Silva')
        ->assertDontSee('João Souza');
});

test('searching resets pagination to the first page', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    AssistedPerson::factory()->for($team)->count(11)->create(['name' => 'Zeca']);
    $team->assistedPeople()->create(['name' => 'Maria Silva']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->call('nextPage')
        ->assertSet('paginators.page', 2)
        ->set('search', 'Maria')
        ->assertSet('paginators.page', 1);
});

test('clearing the search restores the full list', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $team->assistedPeople()->create(['name' => 'Maria Silva']);
    $team->assistedPeople()->create(['name' => 'João Souza']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->set('search', 'Maria')
        ->set('search', '')
        ->assertSee('Maria Silva')
        ->assertSee('João Souza');
});

test('the index shows a distinct empty state when the search has no matches', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $team->assistedPeople()->create(['name' => 'Maria Silva']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->set('search', 'Nonexistent')
        ->assertSee(__('No assisted people match your search.'))
        ->assertDontSee(__('No assisted people have been registered yet.'));
});

test('the index shows the email above the phone, each only when registered', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $team->assistedPeople()->create(['name' => 'Ana', 'phone' => '11987654321', 'email' => 'ana@example.com']);
    $team->assistedPeople()->create(['name' => 'Bruno', 'email' => 'bruno@example.com']);
    $team->assistedPeople()->create(['name' => 'Carla', 'phone' => '11912345678']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->assertSeeInOrder(['Ana', 'ana@example.com', '(11) 98765-4321'])
        ->assertSee('bruno@example.com')
        ->assertSee('(11) 91234-5678');
});

test('the index splits the address into a street line and a city line', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $team->assistedPeople()->create([
        'name' => 'Ana',
        'street' => 'Rua das Flores',
        'number' => '100',
        'district' => 'Centro',
        'city' => 'Uberlândia',
        'state' => 'MG',
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->assertSee('Rua das Flores, 100 - Centro')
        ->assertSee('Uberlândia - MG');
});

test('the index shows the age in years, or in months when under a year old', function (int $years, int $months, bool $expectYears) {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $team->assistedPeople()->create([
        'name' => 'Ana',
        'birth_date' => today()->subYearsNoOverflow($years)->subMonthsNoOverflow($months)->toDateString(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    $expected = $expectYears
        ? trans_choice(':count year|:count years', $years)
        : trans_choice(':count month|:count months', $months);

    Livewire::test('pages::assisted-people.index')
        ->assertSee($expected)
        ->assertDontSee($expectYears
            ? trans_choice(':count month|:count months', $months)
            : trans_choice(':count year|:count years', $years));
})->with([
    'a single whole year, ignoring extra months' => [1, 2, true],
    'whole years, plural' => [5, 0, true],
    'a single month, under a year' => [0, 1, false],
    'months only, plural, under a year' => [0, 2, false],
]);

test('each row links to the assisted person history', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $assistedPerson = $team->assistedPeople()->create(['name' => 'Ana']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->assertSeeHtml(route('assisted-people.show', ['assistedPerson' => $assistedPerson]));
});

test('members can delete an assisted person', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $assistedPerson = $team->assistedPeople()->create(['name' => 'Maria Silva']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->set('confirmingDeletion', true)
        ->call('deleteAssistedPerson', $assistedPerson->id)
        ->assertHasNoErrors()
        ->assertSet('confirmingDeletion', false);

    $this->assertSoftDeleted('assisted_people', ['id' => $assistedPerson->id]);
});

test('deleting an assisted person removes it from the index', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $assistedPerson = $team->assistedPeople()->create(['name' => 'Maria Silva']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->assertSee('Maria Silva')
        ->call('deleteAssistedPerson', $assistedPerson->id)
        ->assertDontSee('Maria Silva');
});

test('members cannot delete another team assisted person', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $team = teamOwnedBy($owner);
    $outsiderTeam = teamOwnedBy($outsider);

    $assistedPerson = $team->assistedPeople()->create(['name' => 'Maria Silva']);

    $this->actingAs($outsider);
    $outsider->switchTeam($outsiderTeam);

    Livewire::test('pages::assisted-people.index')
        ->call('deleteAssistedPerson', $assistedPerson->id)
        ->assertNotFound();

    expect($assistedPerson->fresh()->trashed())->toBeFalse();
});

test('the delete confirmation tells apart people with a history from new registrations', function () {
    $this->travelTo(now()->setDate(2026, 12, 14)->setTime(11, 6));

    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $withHistory = AssistedPerson::factory()->for($team)->create(['name' => 'Priscilla Xavier', 'birth_date' => '1992-01-30']);
    $newRegistration = AssistedPerson::factory()->for($team)->create(['name' => 'Priscila Xavier']);

    Appointment::factory()->for($team)->for($withHistory)->create(['scheduled_on' => '2025-08-11', 'status' => AppointmentStatus::Completed]);
    Appointment::factory()->for($team)->for($withHistory)->create(['scheduled_on' => '2026-02-02', 'status' => AppointmentStatus::Completed]);
    Appointment::factory()->for($team)->for($withHistory)->create(['scheduled_on' => '2025-09-01', 'status' => AppointmentStatus::NoShow]);

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::assisted-people.index');
    $summaries = collect($component->instance()->assistedPeople->items())
        ->mapWithKeys(fn (AssistedPerson $person) => [$person->id => (fn () => $this->deletionSummary($person))->call($component->instance())]);

    expect($summaries[$withHistory->id])
        ->history->toBe('2 atendimentos concluídos, o último em 02/02/2026')
        ->details->toBe('Nascido(a) em 30/01/1992')
        ->hasHistory->toBeTrue()
        ->and($summaries[$newRegistration->id])
        ->history->toBe('Nenhum atendimento concluído. Cadastrado em 14/12/2026 às 11:06.')
        ->hasHistory->toBeFalse();
});

test('deleting an assisted person keeps their appointments', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $assistedPerson = AssistedPerson::factory()->for($team)->create();
    $appointment = Appointment::factory()->for($team)->for($assistedPerson)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->call('deleteAssistedPerson', $assistedPerson->id);

    expect($appointment->fresh())->not->toBeNull();
});

test('the postal code lookup fills the blank address fields', function () {
    Http::fake([
        'brasilapi.com.br/api/cep/v2/01310100' => Http::response([
            'cep' => '01310100',
            'street' => 'Avenida Paulista',
            'neighborhood' => 'Bela Vista',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]),
    ]);

    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->set('postalCode', '01310-100')
        ->assertSet('street', 'Avenida Paulista')
        ->assertSet('district', 'Bela Vista')
        ->assertSet('city', 'São Paulo')
        ->assertSet('state', 'SP');
});

test('the index sorts the assisted people by the clicked column and flips the direction', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    AssistedPerson::factory()->for($team)->create(['name' => 'Bruno Lima', 'city' => 'Campinas', 'birth_date' => '1990-01-01']);
    AssistedPerson::factory()->for($team)->create(['name' => 'Ana Souza', 'city' => 'Santos', 'birth_date' => '2000-01-01']);
    AssistedPerson::factory()->for($team)->create(['name' => 'Carla Dias', 'city' => 'Bauru', 'birth_date' => null]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->call('sort', 'name')
        ->assertSeeInOrder(['Ana Souza', 'Bruno Lima', 'Carla Dias'])
        ->call('sort', 'name')
        ->assertSet('sortDirection', 'desc')
        ->assertSeeInOrder(['Carla Dias', 'Bruno Lima', 'Ana Souza'])
        ->call('sort', 'address')
        ->assertSeeInOrder(['Carla Dias', 'Bruno Lima', 'Ana Souza'])
        ->call('sort', 'age')
        ->assertSeeInOrder(['Ana Souza', 'Bruno Lima', 'Carla Dias'])
        ->call('sort', 'age')
        ->assertSeeInOrder(['Bruno Lima', 'Ana Souza', 'Carla Dias'])
        ->call('sort', 'password')
        ->assertSet('sortBy', 'age');
});

test('a new assisted person receives notifications unless the member turns them off', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.create')
        ->assertSet('receivesNotifications', true)
        ->set('name', 'Maria Silva')
        ->call('createAssistedPerson');

    Livewire::test('pages::assisted-people.create')
        ->set('name', 'João Souza')
        ->set('receivesNotifications', false)
        ->call('createAssistedPerson');

    expect($team->assistedPeople()->where('name', 'Maria Silva')->sole()->receives_notifications)->toBeTrue()
        ->and($team->assistedPeople()->where('name', 'João Souza')->sole()->receives_notifications)->toBeFalse();
});

test('members can turn notifications back on for an assisted person who unsubscribed', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $assistedPerson = AssistedPerson::factory()->for($team)->withoutNotifications()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.edit', ['assistedPerson' => $assistedPerson])
        ->assertSet('receivesNotifications', false)
        ->set('receivesNotifications', true)
        ->call('updateAssistedPerson')
        ->assertHasNoErrors();

    expect($assistedPerson->fresh()->receives_notifications)->toBeTrue();
});

test('the deleted filter lists only the deleted assisted people', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva']);
    AssistedPerson::factory()->for($team)->create(['name' => 'Joana Souza'])->delete();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->assertSee('Maria Silva')
        ->assertDontSee('Joana Souza')
        ->set('showDeleted', true)
        ->assertSee('Joana Souza')
        ->assertSee('Excluído em')
        ->assertDontSee('Maria Silva');
});

test('members can restore a deleted assisted person with their appointments', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $assistedPerson = AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva']);
    $appointment = Appointment::factory()->for($team)->for($assistedPerson)->create();
    $assistedPerson->delete();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::assisted-people.index')
        ->set('showDeleted', true)
        ->call('restoreAssistedPerson', $assistedPerson->id)
        ->assertDontSee('Maria Silva')
        ->set('showDeleted', false)
        ->assertSee('Maria Silva');

    expect($assistedPerson->fresh()->trashed())->toBeFalse()
        ->and($assistedPerson->appointments()->pluck('id')->all())->toBe([$appointment->id]);
});

test('members cannot restore another team assisted person', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $team = teamOwnedBy($owner);
    $outsiderTeam = teamOwnedBy($outsider);

    $assistedPerson = AssistedPerson::factory()->for($team)->create();
    $assistedPerson->delete();

    $this->actingAs($outsider);
    $outsider->switchTeam($outsiderTeam);

    Livewire::test('pages::assisted-people.index')
        ->call('restoreAssistedPerson', $assistedPerson->id)
        ->assertNotFound();

    expect($assistedPerson->fresh()->trashed())->toBeTrue();
});
