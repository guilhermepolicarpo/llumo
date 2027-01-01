<?php

use App\Enums\AppointmentMode;
use App\Enums\AppointmentStatus;
use App\Enums\BrazilianState;
use App\Enums\TeamRole;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\AppointmentRecord;
use App\Models\AppointmentType;
use App\Models\AssistedPerson;
use App\Models\Mentor;
use App\Models\User;
use Livewire\Livewire;

test('members can open the appointment pages', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    $this->get(route('appointments.index', ['current_team' => $team]))->assertOk();
    $this->get(route('appointments.create', ['current_team' => $team]))->assertOk();
    $this->get(route('appointments.edit', ['current_team' => $team, 'appointment' => $appointment]))->assertOk();
});

test('members can schedule an appointment', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->create();
    $assistedPerson = AssistedPerson::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->assertSet('scheduledOn', today()->toDateString())
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->set('mode', AppointmentMode::Remote->value)
        ->set('reason', '  Insônia e ansiedade há dois meses  ')
        ->call('selectAssistedPerson', $assistedPerson->id)
        ->set('scheduledOn', today()->addWeek()->toDateString())
        ->set('notes', '  Trazer exames  ')
        ->call('createAppointment')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('appointments.index', ['date' => today()->addWeek()->toDateString()]);

    $appointment = $team->appointments()->sole();

    expect($appointment->appointment_type_id)->toBe($appointmentType->id)
        ->and($appointment->assisted_person_id)->toBe($assistedPerson->id)
        ->and($appointment->mode)->toBe(AppointmentMode::Remote)
        ->and($appointment->reason)->toBe('Insônia e ansiedade há dois meses')
        ->and($appointment->scheduled_on->toDateString())->toBe(today()->addWeek()->toDateString())
        ->and($appointment->notes)->toBe('Trazer exames')
        ->and($appointment->creator_id)->toBe($user->id)
        ->and($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

test('the schedule form can open with the assisted person and date already chosen', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $assistedPerson = AssistedPerson::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::withQueryParams(['assisted_person' => $assistedPerson->id, 'date' => today()->addWeek()->toDateString()])
        ->test('pages::appointments.create')
        ->assertSet('assistedPersonId', $assistedPerson->id)
        ->assertSet('scheduledOn', today()->addWeek()->toDateString());
});

test('the new appointment button carries the listed day', function () {
    actingAsTeamMember(TeamRole::Owner);
    $date = today()->addWeek()->toDateString();

    Livewire::withQueryParams(['date' => $date])
        ->test('pages::appointments.index')
        ->assertSeeHtml(route('appointments.create', ['date' => $date]));
});

test('leaving the schedule form goes back to the list it was opened from', function (array $query, array $listParameters) {
    actingAsTeamMember(TeamRole::Owner);

    Livewire::withQueryParams($query)
        ->test('pages::appointments.create')
        ->assertSet('scheduledOn', today()->toDateString())
        ->assertSeeHtml(route('appointments.index', $listParameters));
})->with([
    'a past day' => fn () => [['date' => today()->subDay()->toDateString()], ['date' => today()->subDay()->toDateString()]],
    'the pending list' => fn () => [['pending' => 1], ['pending' => 1]],
    'an invalid day' => fn () => [['date' => 'amanhã'], ['date' => today()->toDateString()]],
    'no list' => fn () => [[], ['date' => today()->toDateString()]],
]);

test('the schedule form ignores an assisted person of another team and an invalid or past date in its link', function (string $date) {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $outsider = AssistedPerson::factory()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::withQueryParams(['assisted_person' => $outsider->id, 'date' => $date])
        ->test('pages::appointments.create')
        ->assertSet('assistedPersonId', null)
        ->assertSet('scheduledOn', today()->toDateString());
})->with([
    'a date in the past' => fn () => today()->subDay()->toDateString(),
    'a day that does not exist' => '2099-02-31',
    'not a date' => 'amanhã',
]);

test('the appointment fields are validated', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('mode', 'teleport')
        ->set('scheduledOn', '')
        ->call('createAppointment')
        ->assertHasErrors([
            'appointmentTypeId' => 'required',
            'assistedPersonId' => 'required',
            'mode',
            'scheduledOn' => 'required',
        ]);

    expect(Appointment::count())->toBe(0);
});

test('an appointment cannot be scheduled for a past date', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->create();
    $assistedPerson = AssistedPerson::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->call('selectAssistedPerson', $assistedPerson->id)
        ->set('scheduledOn', today()->subDay()->toDateString())
        ->call('createAppointment')
        ->assertHasErrors(['scheduledOn' => 'after_or_equal']);

    expect(Appointment::count())->toBe(0);
});

test('a remote appointment requires the reason the assisted person sought care', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->create();
    $assistedPerson = AssistedPerson::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->set('mode', AppointmentMode::Remote->value)
        ->set('reason', '   ')
        ->call('selectAssistedPerson', $assistedPerson->id)
        ->call('createAppointment')
        ->assertHasErrors(['reason' => 'required']);

    expect(Appointment::count())->toBe(0);
});

test('an in-person appointment does not require the reason and discards one typed before switching mode', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->create();
    $assistedPerson = AssistedPerson::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->set('mode', AppointmentMode::InPerson->value)
        ->set('reason', 'Digitado antes de trocar o modo')
        ->call('selectAssistedPerson', $assistedPerson->id)
        ->call('createAppointment')
        ->assertHasNoErrors();

    expect($team->appointments()->sole()->reason)->toBeNull();
});

test('an appointment on a weekday its type does not take place warns but can still be scheduled', function () {
    $this->travelTo('2026-09-28');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->onWeekdays(Weekday::Thursday)->create(['name' => 'Hidroterapia']);
    $assistedPerson = AssistedPerson::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->call('selectAssistedPerson', $assistedPerson->id)
        ->assertSee('Hidroterapia acontece somente em quintas-feiras.')
        ->set('scheduledOn', '2026-09-30')
        ->call('createAppointment')
        ->assertHasNoErrors();

    expect($team->appointments()->sole()->scheduled_on->toDateString())->toBe('2026-09-30');
});

test('the calendar holds its own type and an exclusive day rejects the other types with a record', function (string $type, string $date, ?string $error) {
    $this->travelTo('2026-09-28');
    [, $team] = actingAsTeamMember(TeamRole::Member);
    $types = [
        'Intervenção' => AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-09-30')->exclusive()->create(['name' => 'Intervenção']),
        'HP' => AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-10-02')->create(['name' => 'HP']),
        'Cura' => AppointmentType::factory()->for($team)->withRecord()->create(['name' => 'Cura']),
        'Retirada' => AppointmentType::factory()->for($team)->create(['name' => 'Retirada']),
    ];
    AppointmentType::factory()->withCalendar('2026-10-01')->exclusive()->create();
    AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-10-01')->exclusive()->trashed()->create();
    AppointmentType::factory()->for($team)->withCalendar('2026-10-01')->exclusive()->create(['uses_calendar' => false]);

    $component = Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $types[$type]->id)
        ->call('selectAssistedPerson', AssistedPerson::factory()->for($team)->create()->id)
        ->set('scheduledOn', $date);

    if ($error === null) {
        $component->assertDontSeeHtml('data-test="appointment-scheduled-day-blocked"')
            ->call('createAppointment')
            ->assertHasNoErrors();

        expect($team->appointments()->sole()->scheduled_on->toDateString())->toBe($date);

        return;
    }

    $component->assertSeeHtml('data-test="appointment-scheduled-day-blocked"')
        ->assertSee($error)
        ->call('createAppointment')
        ->assertHasErrors('scheduledOn');

    expect($team->appointments()->count())->toBe(0);
})->with([
    'the exclusive type on its day' => ['Intervenção', '2026-09-30', null],
    'a type with a record on the exclusive day' => ['Cura', '2026-09-30', 'Esta data é exclusiva para Intervenção.'],
    'a type without a record on the exclusive day' => ['Retirada', '2026-09-30', null],
    'a type with a record on a calendar date that is not exclusive' => ['Cura', '2026-10-02', null],
    'a type outside its calendar' => ['HP', '2026-10-05', 'HP só pode ser agendado nas datas do seu calendário.'],
    'a day exclusive only to another team, a deleted type or a type without a calendar' => ['Cura', '2026-10-01', null],
]);

test('a type that uses a calendar cannot be scheduled while it has no upcoming dates', function (array $dates) {
    $this->travelTo('2026-09-28');
    [, $team] = actingAsTeamMember(TeamRole::Member);
    $type = AppointmentType::factory()->for($team)->withCalendar(...$dates)->create(['name' => 'RLP']);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $type->id)
        ->call('selectAssistedPerson', AssistedPerson::factory()->for($team)->create()->id)
        ->assertSee('que não tem próximas datas.')
        ->call('createAppointment')
        ->assertHasErrors('scheduledOn');
})->with([
    'no dates yet' => [[]],
    'only past dates' => [['2026-06-24']],
]);

test('an appointment already on a day later made exclusive can be edited there but not moved to another one', function () {
    $this->travelTo('2026-09-28');
    [, $team] = actingAsTeamMember(TeamRole::Member);
    AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-09-30', '2026-10-07')->exclusive()->create();
    $appointment = Appointment::factory()->for($team)->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'assisted_person_id' => AssistedPerson::factory()->for($team),
        'scheduled_on' => '2026-09-30',
    ]);

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->set('notes', 'Vem acompanhada.')
        ->call('updateAppointment')
        ->assertHasNoErrors();

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment->fresh()])
        ->set('scheduledOn', '2026-10-07')
        ->call('updateAppointment')
        ->assertHasErrors('scheduledOn');

    expect($appointment->fresh())
        ->notes->toBe('Vem acompanhada.')
        ->scheduled_on->toDateString()->toBe('2026-09-30');
});

test('the form shows how many appointments of the type the chosen date has and the places left', function () {
    $this->travelTo('2026-09-28');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->withDailyLimit(3)->create(['name' => 'Tratamento de Cura']);
    $sameType = ['appointment_type_id' => $appointmentType->id];

    Appointment::factory()->for($team)->count(2)->create($sameType + ['scheduled_on' => '2026-10-07']);
    Appointment::factory()->for($team)->canceled()->create($sameType + ['scheduled_on' => '2026-10-07']);
    Appointment::factory()->for($team)->create(['scheduled_on' => '2026-10-07', 'appointment_type_id' => AppointmentType::factory()->for($team)]);
    Appointment::factory()->create(['scheduled_on' => '2026-10-07']);
    Appointment::factory()->for($team)->create($sameType + ['scheduled_on' => '2026-10-08']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('scheduledOn', '2026-10-07')
        ->assertDontSeeHtml('data-test="appointment-scheduled-day-occupancy"')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->assertSeeHtml('data-test="appointment-scheduled-day-occupancy"')
        ->assertSee('2 agendamentos de Tratamento de Cura em 07/10/2026')
        ->assertSee('1 vaga')
        ->assertDontSeeHtml('data-test="appointment-scheduled-day-full"');
});

test('a date at the daily limit warns but can still be scheduled', function () {
    $this->travelTo('2026-09-28');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->withDailyLimit(1)->create();
    $assistedPerson = AssistedPerson::factory()->for($team)->create();

    Appointment::factory()->for($team)->create(['appointment_type_id' => $appointmentType->id, 'scheduled_on' => '2026-10-07']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->set('scheduledOn', '2026-10-07')
        ->assertSeeHtml('data-test="appointment-scheduled-day-full"')
        ->assertDontSeeHtml('data-test="appointment-scheduled-day-occupancy"')
        ->call('selectAssistedPerson', $assistedPerson->id)
        ->call('createAppointment')
        ->assertHasNoErrors();

    expect($appointmentType->appointments()->count())->toBe(2);
});

test('the occupancy is not shown on a weekday the type does not take place', function () {
    $this->travelTo('2026-09-28');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->onWeekdays(Weekday::Thursday)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->set('scheduledOn', '2026-09-30')
        ->assertDontSeeHtml('data-test="appointment-scheduled-day-occupancy"')
        ->set('scheduledOn', '2026-10-01')
        ->assertSeeHtml('data-test="appointment-scheduled-day-occupancy"');
});

test('the appointment being edited does not take a place on its own date', function () {
    $this->travelTo('2026-09-28');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->withDailyLimit(1)->create();
    $appointment = Appointment::factory()->for($team)->create(['appointment_type_id' => $appointmentType->id, 'scheduled_on' => '2026-10-07']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->assertDontSeeHtml('data-test="appointment-scheduled-day-full"')
        ->assertSeeHtml('data-test="appointment-scheduled-day-occupancy"')
        ->assertSee('1 vaga');
});

test('an assisted person cannot be scheduled twice for the same type on the same day', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->create(['name' => 'Tratamento de Cura']);
    $existing = Appointment::factory()->for($team)->create(['appointment_type_id' => $appointmentType->id, 'scheduled_on' => today()->addWeek()]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->call('selectAssistedPerson', $existing->assisted_person_id)
        ->set('scheduledOn', today()->addWeek()->toDateString())
        ->call('createAppointment')
        ->assertHasErrors(['scheduledOn'])
        ->assertSee('Este assistido já tem um agendamento de Tratamento de Cura neste dia.');

    expect($team->appointments()->count())->toBe(1);
});

test('the same assisted person can be scheduled on the same day for another type or after a cancellation', function (bool $sameType, AppointmentStatus $status, bool $deleted) {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->create();
    $existing = Appointment::factory()->for($team)->create([
        'scheduled_on' => today()->addWeek(),
        'status' => $status,
        'deleted_at' => $deleted ? now() : null,
    ] + ($sameType ? ['appointment_type_id' => $appointmentType->id] : []));

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->call('selectAssistedPerson', $existing->assisted_person_id)
        ->set('scheduledOn', today()->addWeek()->toDateString())
        ->call('createAppointment')
        ->assertHasNoErrors();

    expect($team->appointments()->where('appointment_type_id', $appointmentType->id)->takingPlace()->count())->toBe(1);
})->with([
    'another type' => [false, AppointmentStatus::Scheduled, false],
    'canceled' => [true, AppointmentStatus::Canceled, false],
    'deleted' => [true, AppointmentStatus::Scheduled, true],
]);

test('editing an appointment keeps it from duplicating another one of the same day but not itself', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->create(['scheduled_on' => today()->addWeek()]);
    $other = Appointment::factory()->for($team)->create([
        'appointment_type_id' => $appointment->appointment_type_id,
        'assisted_person_id' => $appointment->assisted_person_id,
        'scheduled_on' => today()->addWeeks(2),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->call('updateAppointment')
        ->assertHasNoErrors();

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->set('scheduledOn', $other->scheduled_on->toDateString())
        ->call('updateAppointment')
        ->assertHasErrors(['scheduledOn']);

    expect($appointment->fresh()->scheduled_on->toDateString())->toBe(today()->addWeek()->toDateString());
});

test('an appointment type or assisted person from another team is rejected', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $otherTeam = teamOwnedBy(User::factory()->create());

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) AppointmentType::factory()->for($otherTeam)->create()->id)
        ->set('assistedPersonId', AssistedPerson::factory()->for($otherTeam)->create()->id)
        ->call('createAppointment')
        ->assertHasErrors(['appointmentTypeId', 'assistedPersonId']);

    expect(Appointment::count())->toBe(0);
});

test('a deleted assisted person cannot be scheduled', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) AppointmentType::factory()->for($team)->create()->id)
        ->set('assistedPersonId', AssistedPerson::factory()->for($team)->trashed()->create()->id)
        ->call('createAppointment')
        ->assertHasErrors(['assistedPersonId']);
});

test('assisted person suggestions only list matching people from the current team', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $otherTeam = teamOwnedBy(User::factory()->create());

    AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva']);
    AssistedPerson::factory()->for($team)->create(['name' => 'João Souza']);
    AssistedPerson::factory()->for($otherTeam)->create(['name' => 'Maria Oliveira']);

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::appointments.create')
        ->set('assistedPersonSearch', 'M');

    expect($component->get('assistedPersonSuggestions'))->toBeEmpty();

    $component->set('assistedPersonSearch', 'Mar')
        ->assertSee('Maria Silva')
        ->assertDontSee('João Souza')
        ->assertDontSee('Maria Oliveira');
});

test('assisted person suggestions list names starting with the search term first', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    foreach (range(1, 10) as $index) {
        AssistedPerson::factory()->for($team)->create(['name' => "Anderson Henrique {$index}"]);
    }

    AssistedPerson::factory()->for($team)->create(['name' => 'Henrique Xavier Sousa']);

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::appointments.create')
        ->set('assistedPersonSearch', 'Henri');

    expect($component->get('assistedPersonSuggestions')->first()->name)->toBe('Henrique Xavier Sousa');

    $component->set('assistedPersonSearch', 'henri sousa');

    expect($component->get('assistedPersonSuggestions')->pluck('name')->all())->toBe(['Henrique Xavier Sousa']);
});

test('assisted person suggestions find accented names as typed and treat wildcards as text', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    AssistedPerson::factory()->for($team)->create(['name' => 'Maria Érica']);
    AssistedPerson::factory()->for($team)->create(['name' => 'Érica Lima']);

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::appointments.create')
        ->set('assistedPersonSearch', 'Éri');

    expect($component->get('assistedPersonSuggestions')->pluck('name')->all())->toBe(['Érica Lima', 'Maria Érica']);

    $component->set('assistedPersonSearch', '%_');

    expect($component->get('assistedPersonSuggestions'))->toBeEmpty();
});

test('an assisted person from another team cannot be selected', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $otherPerson = AssistedPerson::factory()->for(teamOwnedBy(User::factory()->create()))->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->call('selectAssistedPerson', $otherPerson->id)
        ->assertNotFound()
        ->assertSet('assistedPersonId', null);
});

test('the form selects records created from the create modals', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointmentType = AppointmentType::factory()->for($team)->create(['name' => 'Passe']);
    $assistedPerson = AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.create')
        ->dispatch('appointment-type-created', appointmentTypeId: $appointmentType->id)
        ->dispatch('assisted-person-created', assistedPersonId: $assistedPerson->id)
        ->assertSet('appointmentTypeId', (string) $appointmentType->id)
        ->assertSet('assistedPersonId', $assistedPerson->id)
        ->assertSee('Passe')
        ->assertSee('Maria Silva');
});

test('the assisted person suggestions and selection show their contact, age, and address', function () {
    $this->travelTo('2026-09-19 10:00:00');

    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $assistedPerson = AssistedPerson::factory()->for($team)->create([
        'name' => 'Maria Silva',
        'phone' => '11987654321',
        'birth_date' => '1980-05-20',
        'street' => 'Rua das Flores',
        'number' => '12',
        'district' => 'Centro',
        'city' => 'Campinas',
        'state' => BrazilianState::SaoPaulo,
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    $expectedDetails = [
        'Maria Silva',
        $assistedPerson->formatted_age,
        $assistedPerson->contact,
        'Rua das Flores, 12 - Centro, Campinas - SP',
    ];

    Livewire::test('pages::appointments.create')
        ->set('assistedPersonSearch', 'Maria')
        ->assertSeeInOrder($expectedDetails)
        ->call('selectAssistedPerson', $assistedPerson->id)
        ->assertSeeInOrder($expectedDetails);
});

test('members can update an appointment', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inPerson()->withNotes()->create();
    $newType = AppointmentType::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->assertSet('assistedPersonId', $appointment->assisted_person_id)
        ->assertSet('mode', AppointmentMode::InPerson->value)
        ->set('appointmentTypeId', (string) $newType->id)
        ->set('mode', AppointmentMode::Remote->value)
        ->assertSet('reason', '')
        ->set('reason', 'Dores de cabeça frequentes')
        ->set('scheduledOn', today()->addMonth()->toDateString())
        ->set('notes', '')
        ->call('updateAppointment')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('appointments.index', ['date' => today()->addMonth()->toDateString()]);

    $appointment->refresh();

    expect($appointment->appointment_type_id)->toBe($newType->id)
        ->and($appointment->mode)->toBe(AppointmentMode::Remote)
        ->and($appointment->reason)->toBe('Dores de cabeça frequentes')
        ->and($appointment->scheduled_on->toDateString())->toBe(today()->addMonth()->toDateString())
        ->and($appointment->notes)->toBeNull();
});

test('members cannot edit another team appointment', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for(teamOwnedBy(User::factory()->create()))->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->assertForbidden();
});

test('an appointment cannot be edited under another team the user belongs to', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $otherTeam = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->create();

    $this->actingAs($user)
        ->get(route('appointments.edit', ['current_team' => $otherTeam, 'appointment' => $appointment]))
        ->assertNotFound();
});

test('the index lists the current team appointments filtered by name and date', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    Appointment::factory()->for($team)->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva']),
        'scheduled_on' => today(),
    ]);
    Appointment::factory()->for($team)->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'João Souza']),
        'scheduled_on' => today()->addDay(),
    ]);
    $otherTeam = teamOwnedBy(User::factory()->create());
    Appointment::factory()->for($otherTeam)->create([
        'assisted_person_id' => AssistedPerson::factory()->for($otherTeam)->create(['name' => 'Ana Oliveira']),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertSet('date', today()->toDateString())
        ->assertSee('Maria Silva')
        ->assertDontSee('João Souza')
        ->set('date', '')
        ->assertSee('Maria Silva')
        ->assertSee('João Souza')
        ->assertDontSee('Ana Oliveira')
        ->set('search', 'Maria')
        ->assertSee('Maria Silva')
        ->assertDontSee('João Souza')
        ->set('search', '')
        ->set('date', today()->addDay()->toDateString())
        ->assertSee('João Souza')
        ->assertDontSee('Maria Silva');
});

test('the index sorts the appointments by the clicked column and flips the direction', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $appointmentFor = fn (string $name, string $typeName, string $day, ?string $state = null) => Appointment::factory()->for($team)->when($state, fn ($factory) => $factory->{$state}())->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => $name]),
        'appointment_type_id' => AppointmentType::factory()->for($team)->create(['name' => $typeName]),
        'scheduled_on' => $day,
    ]);

    $appointmentFor('Bruno Lima', 'Passe', '2026-09-10', 'canceled');
    $appointmentFor('Ana Souza', 'Palestra', '2026-09-12');
    $appointmentFor('Carla Dias', 'Atendimento', '2026-09-11', 'completed');

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->set('date', '')
        ->call('sort', 'assisted_person')
        ->assertSeeInOrder(['Ana Souza', 'Bruno Lima', 'Carla Dias'])
        ->call('sort', 'assisted_person')
        ->assertSet('sortDirection', 'desc')
        ->assertSeeInOrder(['Carla Dias', 'Bruno Lima', 'Ana Souza'])
        ->call('sort', 'appointment_type')
        ->assertSet('sortDirection', 'asc')
        ->assertSeeInOrder(['Carla Dias', 'Ana Souza', 'Bruno Lima'])
        ->call('sort', 'status')
        ->assertSeeInOrder(['Ana Souza', 'Carla Dias', 'Bruno Lima'])
        ->call('sort', 'date')
        ->assertSeeInOrder(['Bruno Lima', 'Carla Dias', 'Ana Souza'])
        ->call('sort', 'password')
        ->assertSet('sortBy', 'date');
});

test('the day picker marks the days of the month with appointments of the current team', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    foreach (['2026-09-01', '2026-09-26', '2026-09-26', '2026-09-30', '2026-08-31', '2026-10-01'] as $day) {
        Appointment::factory()->for($team)->create(['scheduled_on' => $day]);
    }
    Appointment::factory()->for(teamOwnedBy(User::factory()->create()))->create(['scheduled_on' => '2026-09-15']);

    $this->actingAs($user);
    $user->switchTeam($team);

    $index = Livewire::test('pages::appointments.index')->instance();

    expect($index->appointmentDatesIn('2026-09'))->toEqualCanonicalizing(['2026-09-01', '2026-09-26', '2026-09-30'])
        ->and($index->appointmentDatesIn('setembro'))->toBe([]);
});

test('the index hides the date column while a date filter is applied', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    Appointment::factory()->for($team)->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva']),
        'scheduled_on' => today(),
        'status' => AppointmentStatus::Scheduled,
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertDontSeeHtml('appointments-date-column')
        ->assertSeeHtml('appointment-details-trigger')
        ->set('date', '')
        ->assertSeeHtml('appointments-date-column')
        ->assertSeeHtml('appointment-details-trigger');
});

test('deleting an appointment removes it from the index', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva']),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('appointments.delete-appointment-modal')
        ->call('confirmDeleteAppointment', $appointment->id, 'Maria Silva')
        ->call('deleteAppointment')
        ->assertDispatched('appointment-deleted');

    expect($appointment->fresh()->trashed())->toBeTrue();

    Livewire::test('pages::appointments.index')
        ->assertDontSee('Maria Silva');
});

test('members cannot delete another team appointment', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for(teamOwnedBy(User::factory()->create()))->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('appointments.delete-appointment-modal')
        ->call('confirmDeleteAppointment', $appointment->id, 'Someone')
        ->call('deleteAppointment')
        ->assertNotFound();

    expect($appointment->fresh())->not->toBeNull();
});

test('the index lists the waiting queue by arrival only when waiting is the sole status', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $person = fn (string $name) => AssistedPerson::factory()->for($team)->create(['name' => $name]);

    Appointment::factory()->for($team)->waiting()->create(['received_at' => now()->subMinutes(40), 'assisted_person_id' => $person('Ana Oliveira')]);
    Appointment::factory()->for($team)->waiting()->create(['received_at' => now()->subMinutes(5), 'assisted_person_id' => $person('Carlos Souza')]);
    Appointment::factory()->for($team)->completed()->create(['assisted_person_id' => $person('Bruno Lima')]);
    Appointment::factory()->for($team)->create(['scheduled_on' => today(), 'assisted_person_id' => $person('Maria Silva')]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->set('statuses', [AppointmentStatus::Waiting->value])
        ->assertSeeInOrder(['Ana Oliveira', 'Carlos Souza'])
        ->assertDontSee('Maria Silva')
        ->set('statuses', [AppointmentStatus::Waiting->value, AppointmentStatus::Completed->value])
        ->assertSeeInOrder(['Bruno Lima', 'Carlos Souza', 'Ana Oliveira'])
        ->assertDontSee('Maria Silva');
});

test('the index filters appointments by mode and appointment type', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $passe = AppointmentType::factory()->for($team)->create(['name' => 'Passe']);
    $palestra = AppointmentType::factory()->for($team)->create(['name' => 'Palestra']);
    $person = fn (string $name) => AssistedPerson::factory()->for($team)->create(['name' => $name]);

    $appointment = fn (AppointmentType $type, string $state, string $name) => Appointment::factory()
        ->for($team)
        ->{$state}()
        ->create([
            'scheduled_on' => today(),
            'appointment_type_id' => $type->id,
            'assisted_person_id' => $person($name),
        ]);

    $appointment($passe, 'inPerson', 'Ana Oliveira');
    $appointment($passe, 'remote', 'Bruno Lima');
    $appointment($palestra, 'inPerson', 'Carlos Souza');
    $appointment($palestra, 'remote', 'Diana Rocha');

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->set('mode', AppointmentMode::InPerson->value)
        ->assertSee(['Ana Oliveira', 'Carlos Souza'])
        ->assertDontSee('Bruno Lima')
        ->assertDontSee('Diana Rocha')
        ->set('mode', '')
        ->set('appointmentTypeIds', [(string) $passe->id])
        ->assertSee(['Ana Oliveira', 'Bruno Lima'])
        ->assertDontSee('Carlos Souza')
        ->assertDontSee('Diana Rocha')
        ->set('mode', AppointmentMode::InPerson->value)
        ->assertSee('Ana Oliveira')
        ->assertDontSee('Bruno Lima')
        ->assertDontSee('Carlos Souza')
        ->assertDontSee('Diana Rocha');
});

test('the filters flyout counts each status and appointment type within the other active filters', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $passe = AppointmentType::factory()->for($team)->create();
    $palestra = AppointmentType::factory()->for($team)->create();
    Appointment::factory()->for($team)->waiting()->count(2)->create(['appointment_type_id' => $passe->id]);
    Appointment::factory()->for($team)->remote()->create(['appointment_type_id' => $passe->id, 'scheduled_on' => today()]);
    Appointment::factory()->for($team)->inPerson()->completed()->create(['appointment_type_id' => $palestra->id]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->set('mode', AppointmentMode::InPerson->value)
        ->assertSeeHtml('data-test="appointments-type-count-'.$passe->id.'">2</span>')
        ->assertSeeHtml('data-test="appointments-type-count-'.$palestra->id.'">1</span>')
        ->assertSeeHtml('data-test="appointments-status-count-waiting">2</span>')
        ->assertSeeHtml('data-test="appointments-status-count-completed">1</span>')
        ->assertSee(trans_choice('Show :count appointment|Show :count appointments', 3))
        ->set('appointmentTypeIds', [(string) $passe->id])
        ->assertSeeHtml('data-test="appointments-type-count-'.$palestra->id.'">1</span>')
        ->assertSeeHtml('data-test="appointments-status-count-completed">0</span>')
        ->assertSee(trans_choice('Show :count appointment|Show :count appointments', 2));
});

test('the index filters appointments by attendant', function () {
    $user = User::factory()->create(['name' => 'Joana Attendant']);
    $team = teamOwnedBy($user);
    $colleague = User::factory()->create(['name' => 'Pedro Attendant']);
    $team->members()->attach($colleague, ['role' => TeamRole::Member->value]);
    $person = fn (string $name) => AssistedPerson::factory()->for($team)->create(['name' => $name]);

    Appointment::factory()->for($team)->completed()->create(['attendant_id' => $user->id, 'assisted_person_id' => $person('Ana Oliveira')]);
    Appointment::factory()->for($team)->completed()->create(['attendant_id' => $colleague->id, 'assisted_person_id' => $person('Bruno Lima')]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertSee(__('All attendants'))
        ->set('attendantIds', [(string) $user->id])
        ->assertSee('Ana Oliveira')
        ->assertDontSee('Bruno Lima')
        ->assertSee('Joana Attendant')
        ->set('attendantIds', [(string) $user->id, (string) $colleague->id])
        ->assertSee(__(':count selected', ['count' => 2]))
        ->assertSee(['Ana Oliveira', 'Bruno Lima']);
});

test('the index shows removable chips for the active filters', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    Appointment::factory()->for($team)->waiting()->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva']),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertDontSeeHtml('appointments-active-filters')
        ->set('statuses', [AppointmentStatus::Waiting->value, AppointmentStatus::Completed->value])
        ->set('mode', AppointmentMode::InPerson->value)
        ->assertSeeHtml('appointments-active-filters')
        ->assertSeeHtml('appointments-filters-count')
        ->call('removeFilter', 'statuses', AppointmentStatus::Completed->value)
        ->assertSet('statuses', [AppointmentStatus::Waiting->value])
        ->assertSet('mode', AppointmentMode::InPerson->value)
        ->call('clearFilters')
        ->assertSet('statuses', [])
        ->assertSet('mode', '')
        ->assertDontSeeHtml('appointments-active-filters')
        ->assertSee('Maria Silva');
});

test('the index remembers the flyout filters across visits', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->set('search', 'Maria')
        ->set('statuses', [AppointmentStatus::Waiting->value])
        ->set('mode', AppointmentMode::InPerson->value)
        ->set('attendantIds', [(string) $user->id]);

    Livewire::test('pages::appointments.index')
        ->assertSet('search', '')
        ->assertSet('statuses', [AppointmentStatus::Waiting->value])
        ->assertSet('mode', AppointmentMode::InPerson->value)
        ->assertSet('attendantIds', [(string) $user->id])
        ->assertSet('date', today()->toDateString());
});

test('the index ignores a filter removal for an unknown group', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->set('statuses', [AppointmentStatus::Waiting->value])
        ->call('removeFilter', 'perPage', AppointmentStatus::Waiting->value)
        ->assertSet('statuses', [AppointmentStatus::Waiting->value])
        ->assertSet('perPage', 5);
});

test('the details flyout shows the assisted person, their last visit, and the appointment', function () {
    $this->travelTo('2026-09-21 10:00:00');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $assistedPerson = AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva', 'phone' => '16999998888']);
    $appointment = Appointment::factory()->for($team)->for($assistedPerson)->remote()->create([
        'scheduled_on' => '2026-09-21',
        'reason' => 'Insônia e ansiedade há dois meses',
        'notes' => 'Trazer exames',
    ]);
    Appointment::factory()->for($team)->for($assistedPerson)->completed()->create(['scheduled_on' => '2026-09-10']);
    Appointment::factory()->for($team)->for($assistedPerson)->canceled()->create(['scheduled_on' => '2026-09-15']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertDontSeeHtml('data-test="appointment-details"')
        ->call('showAppointment', $appointment->id)
        ->assertSet('selectedAppointmentId', $appointment->id)
        ->assertDispatched('modal-show', name: 'appointment-details')
        ->assertSeeHtml('data-test="appointment-details"')
        ->assertSee($assistedPerson->formatted_phone)
        ->assertSee('Insônia e ansiedade há dois meses')
        ->assertSee('Trazer exames')
        ->assertSeeHtml('data-test="appointment-edit-button"')
        ->assertSee('10/09/2026')
        ->assertDontSee('15/09/2026');
});

test('the details flyout flags the assisted person first visit and dates the last one otherwise', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $firstVisit = Appointment::factory()->for($team)->create();
    $returningPerson = AssistedPerson::factory()->for($team)->create();
    Appointment::factory()->for($team)->for($returningPerson)->completed()->create(['scheduled_on' => '2026-08-20']);
    $returning = Appointment::factory()->for($team)->for($returningPerson)->create(['scheduled_on' => '2026-09-10']);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $firstVisit->id)
        ->assertSeeHtml('data-test="appointment-details-first-visit"')
        ->assertDontSeeHtml('data-test="appointment-details-last-visit"')
        ->call('showAppointment', $returning->id)
        ->assertDontSeeHtml('data-test="appointment-details-first-visit"')
        ->assertSee(__('Last visit').': 20/08/2026');
});

test('the details flyout flags an appointment scheduled from a record as a return', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $assistedPerson = AssistedPerson::factory()->for($team)->create();
    $return = Appointment::factory()->for($team)->for($assistedPerson)->create(['scheduled_on' => '2026-09-10']);
    $scheduledElsewhere = Appointment::factory()->for($team)->for($assistedPerson)->create(['scheduled_on' => '2026-09-17']);
    AppointmentRecord::factory()
        ->for(Appointment::factory()->for($team)->for($assistedPerson)->completed()->create(['scheduled_on' => '2026-08-20']))
        ->create(['return_appointment_id' => $return]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $return->id)
        ->assertSeeHtml('data-test="appointment-details-return"')
        ->assertDontSeeHtml('data-test="appointment-details-first-visit"')
        ->call('showAppointment', $scheduledElsewhere->id)
        ->assertDontSeeHtml('data-test="appointment-details-return"');
});

test('the details flyout cannot open another team appointment', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for(teamOwnedBy(User::factory()->create()))->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $appointment->id)
        ->assertNotFound();
});

test('the details flyout opens the record only for completed appointments that use one', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $withRecord = Appointment::factory()->for($team)->completed()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $withoutRecord = Appointment::factory()->for($team)->completed()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $withRecord->id)
        ->assertSeeHtml('data-test="appointment-details-record-button"')
        ->assertDontSeeHtml('data-test="appointment-edit-button"')
        ->call('showAppointment', $withoutRecord->id)
        ->assertDontSeeHtml('data-test="appointment-details-record-button"');
});

test('the details flyout hides its footer when the appointment has no action left', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $completed = Appointment::factory()->for($team)->completed()->create();
    $scheduled = Appointment::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $completed->id)
        ->assertDontSeeHtml('data-test="appointment-details-actions"')
        ->call('showAppointment', $scheduled->id)
        ->assertSeeHtml('data-test="appointment-details-actions"');
});

test('the details flyout shows the arrival and how long a person who is still here has been waiting', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $waiting = Appointment::factory()->for($team)->waiting()->create();
    $completed = Appointment::factory()->for($team)->inPerson()->completed()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $waiting->id)
        ->assertSee(__('Arrived at :time', ['time' => $waiting->received_at->format('H:i')]))
        ->assertSeeHtml('data-test="appointment-details-waiting-for"')
        ->call('showAppointment', $completed->id)
        ->assertSee(__('Arrived at :time', ['time' => $completed->received_at->format('H:i')]))
        ->assertDontSeeHtml('data-test="appointment-details-waiting-for"');
});

test('the details flyout credits the record mentor only when there is one and always presents who entered it in the system', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $withMentor = Appointment::factory()->for($team)->completed()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    AppointmentRecord::factory()->for($withMentor)->create([
        'mentor_id' => Mentor::factory()->for($team)->create(['name' => 'Dona Ana']),
    ]);
    $withoutRecord = Appointment::factory()->for($team)->completed()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $withMentor->id)
        ->assertSeeHtml('data-test="appointment-details-mentor"')
        ->assertSee('Dona Ana')
        ->assertDontSee(__('Attendant: :name', ['name' => $withMentor->attendant->name]))
        ->assertSee(__('Entered in the system by :user, from :start to :end.', [
            'user' => $withMentor->attendant->name,
            'start' => $withMentor->started_at->format('H:i'),
            'end' => $withMentor->finished_at->format('H:i'),
        ]))
        ->call('showAppointment', $withoutRecord->id)
        ->assertDontSeeHtml('data-test="appointment-details-mentor"')
        ->assertSee(__('Entered in the system by :user, from :start to :end.', [
            'user' => $withoutRecord->attendant->name,
            'start' => $withoutRecord->started_at->format('H:i'),
            'end' => $withoutRecord->finished_at->format('H:i'),
        ]));
});

test('the details flyout shows the system entry time once when it started and finished in the same minute', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->completed()->create([
        'attendant_id' => User::factory()->create(['name' => 'Pedro Alves']),
        'started_at' => today()->setTime(17, 49, 5),
        'finished_at' => today()->setTime(17, 49, 50),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $appointment->id)
        ->assertSee(__('Entered in the system by :user, at :start.', ['user' => 'Pedro Alves', 'start' => '17:49']))
        ->assertDontSee(__('Entered in the system by :user, from :start to :end.', ['user' => 'Pedro Alves', 'start' => '17:49', 'end' => '17:49']));
});

test('the details flyout presents who scheduled the appointment and when', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $this->travelTo(today()->setTime(14, 32));
    $withCreator = Appointment::factory()->for($team)->create(['creator_id' => User::factory()->create(['name' => 'Marta Reis'])]);
    $withoutCreator = Appointment::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $withCreator->id)
        ->assertSee(__('by :user on :date at :time', ['user' => 'Marta Reis', 'date' => today()->format('d/m/Y'), 'time' => '14:32']))
        ->assertDontSeeHtml('data-test="appointment-details-system-entry"')
        ->call('showAppointment', $withoutCreator->id)
        ->assertSee(__('on :date at :time', ['date' => today()->format('d/m/Y'), 'time' => '14:32']))
        ->assertDontSee(__('by :user on :date at :time', ['user' => 'Marta Reis', 'date' => today()->format('d/m/Y'), 'time' => '14:32']));
});

test('the details flyout timeline marks the attendance in progress with who is attending and the conclusion still ahead', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inPerson()->inProgress()->create([
        'attendant_id' => User::factory()->create(['name' => 'Pedro Alves']),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $appointment->id)
        ->assertSeeHtml('data-test="appointment-details-arrival" data-state="done"')
        ->assertSeeHtml('data-test="appointment-details-attending" data-state="current"')
        ->assertSee(__('Attendant: :name', ['name' => 'Pedro Alves']))
        ->assertSeeHtml('data-test="appointment-details-conclusion" data-state="upcoming"');
});

test('the details flyout timeline ends at the no-show and skips the arrival of remote appointments', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $noShow = Appointment::factory()->for($team)->noShow()->create();
    $remote = Appointment::factory()->for($team)->remote()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $noShow->id)
        ->assertSeeHtml('data-test="appointment-details-arrival" data-state="missed"')
        ->assertDontSeeHtml('data-test="appointment-details-attending"')
        ->assertDontSeeHtml('data-test="appointment-details-conclusion"')
        ->call('showAppointment', $remote->id)
        ->assertDontSeeHtml('data-test="appointment-details-arrival"')
        ->assertSeeHtml('data-test="appointment-details-attending" data-state="upcoming"');
});

test('deleting the appointment closes the details flyout', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $appointment->id)
        ->call('appointmentDeleted')
        ->assertSet('selectedAppointmentId', null)
        ->assertDispatched('modal-close', name: 'appointment-details')
        ->assertDontSeeHtml('data-test="appointment-details"');
});

test('the appointments list goes back to the first page when the search, the day, the page size or a filter changes', function (string $property, mixed $value) {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    Appointment::factory()->for($team)->count(6)->create(['scheduled_on' => today()]);

    Livewire::test('pages::appointments.index')
        ->call('nextPage')
        ->assertSet('paginators.page', 2)
        ->set($property, $value)
        ->assertSet('paginators.page', 1);
})->with([
    'search' => ['search', 'Ana'],
    'day' => ['date', ''],
    'page size' => ['perPage', 10],
    'filter' => ['statuses', [AppointmentStatus::Scheduled->value]],
]);
