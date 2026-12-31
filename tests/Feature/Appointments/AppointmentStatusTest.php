<?php

use App\Enums\AppointmentAction;
use App\Enums\AppointmentStatus;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\AppointmentRecord;
use App\Models\AppointmentType;
use App\Models\AssistedPerson;
use App\Models\Mentor;
use App\Models\User;
use Database\Factories\AppointmentFactory;
use Livewire\Livewire;

test('members move an appointment through the attendance flow', function () {
    $this->travelTo('2026-09-19 19:30:00');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inPerson()->create(['scheduled_on' => '2026-09-19']);

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::appointments.index')
        ->call('perform', $appointment->id, 'receive')
        ->assertDispatched('toast-show');

    expect($appointment->fresh())
        ->status->toBe(AppointmentStatus::Waiting)
        ->received_at->toDateTimeString()->toBe('2026-09-19 19:30:00');

    $this->travelTo('2026-09-19 19:45:00');
    $component->call('perform', $appointment->id, 'start');

    expect($appointment->fresh())
        ->status->toBe(AppointmentStatus::InProgress)
        ->started_at->toDateTimeString()->toBe('2026-09-19 19:45:00')
        ->attendant_id->toBe($user->id);

    $this->travelTo('2026-09-19 20:10:00');
    $component->call('perform', $appointment->id, 'complete');

    expect($appointment->fresh())
        ->status->toBe(AppointmentStatus::Completed)
        ->received_at->toDateTimeString()->toBe('2026-09-19 19:30:00')
        ->started_at->toDateTimeString()->toBe('2026-09-19 19:45:00')
        ->finished_at->toDateTimeString()->toBe('2026-09-19 20:10:00')
        ->attendant_id->toBe($user->id);
});

test('completing an appointment someone else started records the member who completed it', function () {
    $this->travelTo('2026-09-19 20:10:00');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('perform', $appointment->id, 'complete');

    expect($appointment->fresh())
        ->status->toBe(AppointmentStatus::Completed)
        ->attendant_id->toBe($user->id)
        ->started_at->toDateTimeString()->toBe('2026-09-19 20:10:00')
        ->finished_at->toDateTimeString()->toBe('2026-09-19 20:10:00');
});

test('each action moves the appointment to its next status', function (Closure $state, string $action, AppointmentStatus $expectedStatus, array $expectedAttributes) {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = $state(Appointment::factory()->for($team))->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('perform', $appointment->id, $action);

    $appointment->refresh();

    expect($appointment->status)->toBe($expectedStatus)
        ->and($appointment->only(array_keys($expectedAttributes)))->toBe($expectedAttributes);
})->with([
    'undo reception' => [fn (AppointmentFactory $factory) => $factory->waiting(), 'undo_reception', AppointmentStatus::Scheduled, ['received_at' => null]],
    'return to queue' => [fn (AppointmentFactory $factory) => $factory->inPerson()->inProgress(), 'return_to_queue', AppointmentStatus::Waiting, ['started_at' => null, 'attendant_id' => null]],
    'mark as no-show' => [fn (AppointmentFactory $factory) => $factory->inPerson(), 'mark_as_no_show', AppointmentStatus::NoShow, []],
    'cancel' => [fn (AppointmentFactory $factory) => $factory, 'cancel', AppointmentStatus::Canceled, []],
    'reopen a no-show' => [fn (AppointmentFactory $factory) => $factory->noShow(), 'reopen', AppointmentStatus::Scheduled, []],
    'reopen a canceled appointment' => [fn (AppointmentFactory $factory) => $factory->canceled(), 'reopen', AppointmentStatus::Scheduled, []],
]);

test('actions that need confirmation open the modal instead of running right away', function (string $action, AppointmentStatus $expectedStatus) {
    $this->travelTo('2026-09-19 19:30:00');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inPerson()->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Maria Silva']),
        'scheduled_on' => '2026-09-19',
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    $index = Livewire::test('pages::appointments.index')
        ->assertSeeHtml("\$dispatch('confirm-appointment-action', { appointmentId: {$appointment->id}, action: '{$action}', appointmentDescription: 'Maria Silva (19\\/09\\/2026)' })");

    Livewire::test('appointments.confirm-appointment-action-modal')
        ->call('confirmAppointmentAction', $appointment->id, $action, 'Maria Silva (19/09/2026)')
        ->assertSee('Maria Silva (19/09/2026)')
        ->call('confirm')
        ->assertDispatched('appointment-action-confirmed', appointmentId: $appointment->id, action: $action);

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);

    $index->dispatch('appointment-action-confirmed', appointmentId: $appointment->id, action: $action);

    expect($appointment->fresh()->status)->toBe($expectedStatus);
})->with([
    'mark as no-show' => ['mark_as_no_show', AppointmentStatus::NoShow],
    'cancel' => ['cancel', AppointmentStatus::Canceled],
]);

test('an action that does not apply to the current status is rejected', function (Closure $state, string $action) {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = $state(Appointment::factory()->for($team))->create();
    $originalStatus = $appointment->status;

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('perform', $appointment->id, $action)
        ->assertDispatched('toast-show');

    expect($appointment->fresh()->status)->toBe($originalStatus);
})->with([
    'complete a scheduled appointment' => [fn (AppointmentFactory $factory) => $factory->state(['scheduled_on' => today()]), 'complete'],
    'receive on another day' => [fn (AppointmentFactory $factory) => $factory->inPerson()->state(['scheduled_on' => today()->addDay()]), 'receive'],
    'reopen a completed appointment' => [fn (AppointmentFactory $factory) => $factory->completed(), 'reopen'],
]);

test('an unknown action is not found', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('perform', $appointment->id, 'teleport')
        ->assertNotFound();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

test('members cannot move another team appointment', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for(teamOwnedBy(User::factory()->create()))->create(['scheduled_on' => today()]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('perform', $appointment->id, 'receive')
        ->assertNotFound();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

test('appointments can only be edited or deleted while scheduled', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->waiting()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    $this->get(route('appointments.edit', ['current_team' => $team, 'appointment' => $appointment]))
        ->assertForbidden();

    Livewire::test('appointments.delete-appointment-modal')
        ->call('confirmDeleteAppointment', $appointment->id, 'Someone')
        ->call('deleteAppointment')
        ->assertForbidden();

    expect($appointment->fresh()->trashed())->toBeFalse();
});

test('the index filters appointments by status and lists the waiting queue by arrival', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $person = fn (string $name) => AssistedPerson::factory()->for($team)->create(['name' => $name]);

    Appointment::factory()->for($team)->create(['scheduled_on' => today(), 'assisted_person_id' => $person('Maria Silva')]);
    Appointment::factory()->for($team)->waiting()->create(['received_at' => now()->subMinutes(40), 'assisted_person_id' => $person('Ana Oliveira')]);
    Appointment::factory()->for($team)->waiting()->create(['received_at' => now()->subMinutes(5), 'assisted_person_id' => $person('Carlos Souza')]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertSee(['Maria Silva', 'Carlos Souza', 'Ana Oliveira'])
        ->set('statuses', [AppointmentStatus::Waiting->value])
        ->assertDontSee('Maria Silva')
        ->assertSeeInOrder(['Ana Oliveira', 'Carlos Souza']);
});

test('the index offers only the actions available for each appointment', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    Appointment::factory()->for($team)->completed()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertSeeHtml('data-test="appointment-status-badge"')
        ->assertDontSeeHtml('data-test="appointment-actions-trigger"')
        ->assertDontSeeHtml('data-test="appointment-edit-menu-item"');
});

test('the index describes where each appointment stands below its status', function () {
    $this->travelTo('2026-09-19 10:00:00');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    Appointment::factory()->for($team)->inPerson()->create(['scheduled_on' => today()]);
    Appointment::factory()->for($team)->waiting()->create(['received_at' => '2026-09-19 09:42:00']);
    Appointment::factory()->for($team)->inProgress()->create(['attendant_id' => User::factory()->create(['name' => 'Joana Lima'])]);
    $withMentor = Appointment::factory()->for($team)->completed()->create(['attendant_id' => User::factory()->create(['name' => 'Pedro Alves'])]);
    AppointmentRecord::factory()->for($withMentor)->create(['mentor_id' => Mentor::factory()->for($team)->create(['name' => 'Dona Ana'])]);
    Appointment::factory()->for($team)->completed()->create(['attendant_id' => User::factory()->create(['name' => 'Rita Costa'])]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertSee(__('Not arrived yet'))
        ->assertSee(__('Arrived at :time', ['time' => '09:42']).' · '.now()->subMinutes(18)->diffForHumans(short: true))
        ->assertSee(__('Attendant: :name', ['name' => 'Joana Lima']))
        ->assertSee(__('by :name', ['name' => 'Dona Ana']))
        ->assertDontSee('Pedro Alves')
        ->assertDontSee('Rita Costa');
});

test('the edit page offers the actions available for the appointment', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $today = Appointment::factory()->for($team)->inPerson()->create(['scheduled_on' => today()]);
    $tomorrow = Appointment::factory()->for($team)->create(['scheduled_on' => today()->addDay()]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.edit', ['appointment' => $today])
        ->assertSeeHtml('data-test="appointment-action-receive"')
        ->assertSeeHtml('data-test="appointment-action-mark_as_no_show"')
        ->assertSeeHtml('data-test="appointment-action-cancel"')
        ->assertSeeHtml('data-test="appointment-delete-menu-item"');

    Livewire::test('pages::appointments.edit', ['appointment' => $tomorrow])
        ->assertDontSeeHtml('data-test="appointment-action-receive"')
        ->assertSeeHtml('data-test="appointment-action-cancel"');
});

test('performing an action from the edit page moves the appointment and returns to the index', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $received = Appointment::factory()->for($team)->inPerson()->create(['scheduled_on' => today()]);
    $canceled = Appointment::factory()->for($team)->create(['scheduled_on' => today()]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.edit', ['appointment' => $received])
        ->call('perform', $received->id, 'receive')
        ->assertRedirect(route('appointments.index', ['date' => $received->scheduled_on->toDateString()]));

    Livewire::test('pages::appointments.edit', ['appointment' => $canceled])
        ->dispatch('appointment-action-confirmed', appointmentId: $received->id, action: 'cancel')
        ->assertNotFound();

    Livewire::test('pages::appointments.edit', ['appointment' => $canceled])
        ->dispatch('appointment-action-confirmed', appointmentId: $canceled->id, action: 'cancel')
        ->assertRedirect(route('appointments.index', ['date' => $canceled->scheduled_on->toDateString()]));

    expect($received->fresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($canceled->fresh()->status)->toBe(AppointmentStatus::Canceled);
});

test('deleting from the edit page returns to the index', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::appointments.edit', ['appointment' => $appointment]);

    $appointment->delete();

    $component->call('appointmentDeleted')
        ->assertRedirect(route('appointments.index', ['date' => $appointment->scheduled_on->toDateString()]));
});

test('appointments never received are marked as no-show after their day', function () {
    $this->travelTo('2026-09-20 00:05:00');
    $team = teamOwnedBy(User::factory()->create());

    $missed = Appointment::factory()->for($team)->inPerson()->create(['scheduled_on' => '2026-09-19']);
    $scheduledForToday = Appointment::factory()->for($team)->create(['scheduled_on' => '2026-09-20']);
    $leftWaiting = Appointment::factory()->for($team)->waiting()->create(['scheduled_on' => '2026-09-19']);
    $canceled = Appointment::factory()->for($team)->canceled()->create(['scheduled_on' => '2026-09-19']);
    $remote = Appointment::factory()->for($team)->remote()->create(['scheduled_on' => '2026-09-19']);

    $this->artisan('schedule:run')->assertSuccessful();

    expect($remote->fresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and($missed->fresh()->status)->toBe(AppointmentStatus::NoShow)
        ->and($scheduledForToday->fresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and($leftWaiting->fresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($canceled->fresh()->status)->toBe(AppointmentStatus::Canceled);
});

test('remote appointments are attended straight from their schedule, never received nor missed', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $yesterday = Appointment::factory()->for($team)->remote()->create(['scheduled_on' => today()->subDay()]);
    $tomorrow = Appointment::factory()->for($team)->remote()->create(['scheduled_on' => today()->addDay()]);

    $this->actingAs($user);
    $user->switchTeam($team);

    expect(AppointmentAction::availableFor($yesterday))->toBe([AppointmentAction::Start, AppointmentAction::Cancel])
        ->and(AppointmentAction::availableFor($tomorrow))->toBe([AppointmentAction::Cancel]);

    $component = Livewire::test('pages::appointments.index')
        ->call('perform', $yesterday->id, 'receive')
        ->call('perform', $yesterday->id, 'mark_as_no_show');

    expect($yesterday->fresh()->status)->toBe(AppointmentStatus::Scheduled);

    $component->call('perform', $yesterday->id, 'start')
        ->call('perform', $yesterday->id, 'complete');

    expect($yesterday->fresh())
        ->status->toBe(AppointmentStatus::Completed)
        ->received_at->toBeNull();
});

test('in-person appointments from previous days are attended without being received', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $yesterday = Appointment::factory()->for($team)->inPerson()->create(['scheduled_on' => today()->subDay()]);
    $today = Appointment::factory()->for($team)->inPerson()->create(['scheduled_on' => today()]);

    expect(AppointmentAction::Start->isAvailableFor($yesterday))->toBeTrue()
        ->and(AppointmentAction::Receive->isAvailableFor($yesterday))->toBeFalse()
        ->and(AppointmentAction::Start->isAvailableFor($today))->toBeFalse()
        ->and(AppointmentAction::Receive->isAvailableFor($today))->toBeTrue();
});

test('an appointment attended without being received returns to its schedule instead of the queue', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->remote()->inProgress()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('perform', $appointment->id, 'return_to_queue');

    expect($appointment->fresh())
        ->status->toBe(AppointmentStatus::Scheduled)
        ->started_at->toBeNull();
});

test('the index lists the appointments from previous days still awaiting their record', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $person = fn (string $name) => AssistedPerson::factory()->for($team)->create(['name' => $name]);
    Appointment::factory()->for($team)->remote()->create(['scheduled_on' => today()->subDays(2), 'assisted_person_id' => $person('Ana Remota')]);
    Appointment::factory()->for($team)->waiting()->create(['scheduled_on' => today()->subDay(), 'assisted_person_id' => $person('Bruno Aguardando')]);
    Appointment::factory()->for($team)->remote()->create(['scheduled_on' => today(), 'assisted_person_id' => $person('Carla Hoje')]);
    Appointment::factory()->for($team)->completed()->create(['scheduled_on' => today()->subDay(), 'assisted_person_id' => $person('Davi Atendido')]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertSeeHtml('data-test="appointments-pending-callout"')
        ->assertSee(trans_choice(':count appointment from previous days is still awaiting entry.|:count appointments from previous days are still awaiting entry.', 2))
        ->call('showPending')
        ->assertDontSeeHtml('data-test="appointments-pending-callout"')
        ->assertSeeInOrder(['Ana Remota', 'Bruno Aguardando'])
        ->assertDontSee('Carla Hoje')
        ->assertDontSee('Davi Atendido')
        ->call('hidePending')
        ->assertSet('date', today()->toDateString())
        ->assertSee('Carla Hoje')
        ->assertDontSee('Ana Remota');
});

test('the index opens the pending list or the day named in the link', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $person = fn (string $name) => AssistedPerson::factory()->for($team)->create(['name' => $name]);
    Appointment::factory()->for($team)->remote()->create(['scheduled_on' => today()->subDay(), 'assisted_person_id' => $person('Ana Pendente')]);
    Appointment::factory()->for($team)->remote()->create(['scheduled_on' => today()->addDays(2), 'assisted_person_id' => $person('Bruno Depois')]);
    Appointment::factory()->for($team)->remote()->create(['scheduled_on' => today(), 'assisted_person_id' => $person('Carla Hoje')]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::withQueryParams(['pending' => 1])
        ->test('pages::appointments.index')
        ->assertSet('pending', true)
        ->assertSet('date', '')
        ->assertSee('Ana Pendente')
        ->assertDontSee('Carla Hoje');

    Livewire::withQueryParams(['date' => today()->addDays(2)->toDateString()])
        ->test('pages::appointments.index')
        ->assertSet('date', today()->addDays(2)->toDateString())
        ->assertSee('Bruno Depois')
        ->assertDontSee('Carla Hoje');

    Livewire::withQueryParams(['date' => 'not-a-date'])
        ->test('pages::appointments.index')
        ->assertSet('date', today()->toDateString())
        ->assertSee('Carla Hoje');
});

test('the pending list links to its appointments in a way that leads back to it', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->remote()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'scheduled_on' => today()->subDay(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    $editUrl = route('appointments.edit', ['appointment' => $appointment, 'pending' => 1]);
    $attendUrl = route('appointments.attend', ['appointment' => $appointment, 'pending' => 1]);

    Livewire::withQueryParams(['pending' => 1])
        ->test('pages::appointments.index')
        ->assertSeeHtml([$editUrl, $attendUrl, route('appointments.create', ['pending' => 1])]);

    Livewire::withQueryParams(['pending' => 1])
        ->test('pages::appointments.edit', ['appointment' => $appointment])
        ->assertSeeHtml([$attendUrl, route('appointments.index', ['pending' => 1])]);
});

test('actions and deletion on an appointment opened from the pending list go back to it', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    [$canceled, $deleted] = Appointment::factory()->count(2)->for($team)->remote()->create(['scheduled_on' => today()->subDay()]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::withQueryParams(['pending' => 1])
        ->test('pages::appointments.edit', ['appointment' => $canceled])
        ->call('perform', $canceled->id, 'cancel')
        ->assertRedirect(route('appointments.index', ['pending' => 1]));

    Livewire::withQueryParams(['pending' => 1])
        ->test('pages::appointments.edit', ['appointment' => $deleted])
        ->call('appointmentDeleted')
        ->assertRedirect(route('appointments.index', ['pending' => 1]));
});

test('rescheduling an appointment opened from the pending list goes to its new day', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inPerson()->create(['scheduled_on' => today()->subDay()]);
    $newDate = today()->addWeek()->toDateString();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::withQueryParams(['pending' => 1])
        ->test('pages::appointments.edit', ['appointment' => $appointment])
        ->set('scheduledOn', $newDate)
        ->call('updateAppointment')
        ->assertHasNoErrors()
        ->assertRedirect(route('appointments.index', ['date' => $newDate]));
});

test('only owners and admins start or reopen appointments older than seven days, while anyone can still close them', function (TeamRole $role, string $action, bool $isAllowed) {
    $this->travelTo('2026-09-20 19:00:00');
    [, $team] = actingAsTeamMember($role);
    $appointment = Appointment::factory()->for($team)->inPerson()->create([
        'scheduled_on' => '2026-09-12',
        'status' => $action === 'reopen' ? AppointmentStatus::NoShow : AppointmentStatus::Scheduled,
    ]);
    $previousStatus = $appointment->status;

    $component = Livewire::test('pages::appointments.index')
        ->call('perform', $appointment->id, $action);

    if ($isAllowed) {
        expect($appointment->fresh()->status)->not->toBe($previousStatus);
    } else {
        $component->assertForbidden();
        expect($appointment->fresh()->status)->toBe($previousStatus);
    }
})->with([
    'member starting' => [TeamRole::Member, 'start', false],
    'member reopening' => [TeamRole::Member, 'reopen', false],
    'member canceling' => [TeamRole::Member, 'cancel', true],
    'member marking as no-show' => [TeamRole::Member, 'mark_as_no_show', true],
    'admin starting' => [TeamRole::Admin, 'start', true],
    'admin reopening' => [TeamRole::Admin, 'reopen', true],
]);
