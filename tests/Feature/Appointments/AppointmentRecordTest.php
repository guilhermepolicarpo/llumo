<?php

use App\Enums\AppointmentMode;
use App\Enums\AppointmentStatus;
use App\Enums\InfiltrationRemovalPlace;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\AppointmentRecord;
use App\Models\AppointmentType;
use App\Models\AssistedPerson;
use App\Models\FluidicRemedy;
use App\Models\Guidance;
use App\Models\Mentor;
use App\Models\PassType;
use App\Models\User;
use Livewire\Livewire;

test('opening the record of a waiting appointment starts attending it', function () {
    $this->travelTo('2026-09-20 19:45:00');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    $this->get(route('appointments.attend', ['current_team' => $team, 'appointment' => $appointment]))
        ->assertOk()
        ->assertSee('data-test="appointment-record-form"', escape: false);

    expect($appointment->fresh())
        ->status->toBe(AppointmentStatus::InProgress)
        ->started_at->toDateTimeString()->toBe('2026-09-20 19:45:00')
        ->attendant_id->toBe($user->id);
});

test('members fill in the record of the appointment they attend', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->inPerson()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'attendant_id' => $user,
    ]);
    $mentor = Mentor::factory()->for($team)->create();
    $remedies = FluidicRemedy::factory()->for($team)->count(2)->create();
    $guidance = Guidance::factory()->for($team)->create();
    $passType = PassType::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) $mentor->id)
        ->set('form.fluidicRemedyIds', $remedies->map(fn (FluidicRemedy $remedy) => (string) $remedy->id)->all())
        ->set('form.fluidInstructions', ' 3x ao dia ')
        ->set('form.guidanceIds', [(string) $guidance->id])
        ->set("form.guidanceDetails.{$guidance->id}", '7 dias')
        ->call('addPassPrescription')
        ->set('form.passPrescriptions.0.pass_type_id', (string) $passType->id)
        ->set('form.passPrescriptions.0.quantity', 5)
        ->set('form.passPrescriptions.0.mode', AppointmentMode::Remote->value)
        ->set('form.infiltrationSite', 'Braço direito')
        ->assertSet('form.infiltrationRemoveAt', $appointment->scheduled_on->addDays(3)->toDateString())
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtHome->value)
        ->set('form.observations', 'Observação')
        ->call('save')
        ->assertHasNoErrors();

    $record = $appointment->record()->sole();

    expect($record->mentor_id)->toBe($mentor->id)
        ->and($record->fluid_instructions)->toBe('3x ao dia')
        ->and($record->fluidicRemedies->pluck('id')->sort()->values()->all())->toBe($remedies->pluck('id')->sort()->values()->all())
        ->and($record->guidances->sole()->pivot->detail)->toBe('7 dias')
        ->and($record->passPrescriptions->sole()->only(['pass_type_id', 'quantity', 'mode']))->toBe(['pass_type_id' => $passType->id, 'quantity' => 5, 'mode' => AppointmentMode::Remote])
        ->and($record->infiltration_site)->toBe('Braço direito')
        ->and($record->infiltration_remove_at->toDateString())->toBe($appointment->scheduled_on->addDays(3)->toDateString())
        ->and($record->infiltration_removal_place)->toBe(InfiltrationRemovalPlace::AtHome)
        ->and($record->observations)->toBe('Observação')
        ->and($appointment->fresh())
        ->status->toBe(AppointmentStatus::InProgress)
        ->attendant_id->toBe($user->id)
        ->started_at->toDateTimeString()->toBe($appointment->started_at->toDateTimeString());
});

test('completing the appointment saves the record, finishes it and only then offers to print its sheet', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'attendant_id' => $user,
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertDontSeeHtml('data-test="appointment-record-print-button"')
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id)
        ->set('form.observations', 'Tudo certo')
        ->call('complete')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('appointments.index', ['date' => $appointment->scheduled_on->toDateString()]);

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($appointment->record->observations)->toBe('Tudo certo');

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment->fresh()])
        ->assertSeeHtml('data-test="appointment-record-print-button"');
});

test('whoever records an appointment someone else attends takes it over from when they opened the record', function (string $method, AppointmentStatus $status) {
    $this->travelTo('2026-09-20 19:00:00');
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSeeHtml('data-test="appointment-record-other-attendant"');

    $this->travelTo('2026-09-20 19:20:00');

    $component->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id)
        ->call($method)
        ->assertHasNoErrors();

    expect($appointment->fresh())
        ->status->toBe($status)
        ->attendant_id->toBe($user->id)
        ->started_at->toDateTimeString()->toBe('2026-09-20 19:00:00');
})->with([
    'saving' => ['save', AppointmentStatus::InProgress],
    'completing' => ['complete', AppointmentStatus::Completed],
]);

test('finishing or returning to the queue an appointment opened from the pending list goes back to it', function (string $method) {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inPerson()->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'scheduled_on' => today()->subDay(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::withQueryParams(['pending' => 1])
        ->test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSeeHtml(route('appointments.index', ['pending' => 1]))
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id)
        ->call($method)
        ->assertHasNoErrors()
        ->assertRedirect(route('appointments.index', ['pending' => 1]));
})->with(['complete', 'returnToQueue']);

test('returning to the queue keeps the unsaved record as a draft', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inPerson()->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.observations', 'Rascunho')
        ->call('returnToQueue')
        ->assertRedirectToRoute('appointments.index', ['date' => $appointment->scheduled_on->toDateString()]);

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($appointment->record()->exists())->toBeFalse()
        ->and($appointment->recordDraft->data['observations'])->toBe('Rascunho');
});

test('the record fields are validated', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $otherTeam = teamOwnedBy(User::factory()->create());

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) Mentor::factory()->for($otherTeam)->create()->id)
        ->set('form.fluidicRemedyIds', [(string) FluidicRemedy::factory()->for($team)->trashed()->create()->id])
        ->call('addPassPrescription')
        ->set('form.passPrescriptions.0.pass_type_id', (string) PassType::factory()->for($team)->create()->id)
        ->set('form.passPrescriptions.0.quantity', 100)
        ->set('form.infiltrationSite', 'Braço')
        ->set('form.infiltrationRemoveAt', $appointment->scheduled_on->subDay()->toDateString())
        ->call('save')
        ->assertHasErrors([
            'form.mentorId' => 'exists',
            'form.fluidicRemedyIds.0' => 'exists',
            'form.passPrescriptions.0.quantity' => 'between',
            'form.infiltrationRemoveAt' => 'after_or_equal',
            'form.infiltrationRemovalPlace' => 'required_with',
        ]);

    expect($appointment->record()->exists())->toBeFalse();
});

test('only an action that fails validation tells the browser to bring the error into view', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->call('save')
        ->assertHasErrors(['form.mentorId' => 'required'])
        ->assertDispatched('validation-failed')
        ->call('setReturnInDays', 15)
        ->assertHasErrors('form.mentorId')
        ->assertNotDispatched('validation-failed');
});

test('a record field filled without the field it depends on is rejected', function (array $fields, string $missingField) {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'scheduled_on' => '2026-09-20',
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id);

    foreach ($fields as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    $component->call('save')
        ->assertHasErrors(["form.{$missingField}" => 'required_with']);

    expect($appointment->record()->exists())->toBeFalse();
})->with([
    'fluid instructions without a remedy' => [['fluidInstructions' => '3x ao dia'], 'fluidicRemedyIds'],
    'a removal date without the infiltration site' => [['infiltrationRemoveAt' => '2026-09-23', 'infiltrationRemovalPlace' => InfiltrationRemovalPlace::AtHome->value], 'infiltrationSite'],
    'a removal place without the infiltration site' => [['infiltrationRemovalPlace' => InfiltrationRemovalPlace::AtHome->value], 'infiltrationSite'],
]);

test('members cannot open the record of another team appointment', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $otherTeam = teamOwnedBy(User::factory()->create());
    $appointment = Appointment::factory()->for($otherTeam)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($otherTeam)->withRecord(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Waiting);
});

test('an appointment record cannot be opened under another team the user belongs to', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $otherTeam = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->actingAs($user)
        ->get(route('appointments.attend', ['current_team' => $otherTeam, 'appointment' => $appointment]))
        ->assertNotFound();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Waiting);
});

test('the record of a remote appointment opens straight from its schedule', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->remote()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'scheduled_on' => today(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    $this->get(route('appointments.attend', ['current_team' => $team, 'appointment' => $appointment]))
        ->assertOk();

    expect($appointment->fresh())
        ->status->toBe(AppointmentStatus::InProgress)
        ->received_at->toBeNull();
});

test('appointment types without a record have no record screen', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->waiting()->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    $this->get(route('appointments.attend', ['current_team' => $team, 'appointment' => $appointment]))
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Waiting);
});

test('completed records stay editable and the index opens them', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->completed()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    AppointmentRecord::factory()->for($appointment)->create(['observations' => 'Anotação', 'mentor_id' => Mentor::factory()->for($team)]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->call('showAppointment', $appointment->id)
        ->assertSeeHtml('data-test="appointment-details-record-button"')
        ->assertSeeHtml(route('appointments.attend', ['current_team' => $team, 'appointment' => $appointment]));

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.observations', 'Anotação')
        ->assertDontSeeHtml('data-test="appointment-record-complete-button"')
        ->assertSeeHtml('data-test="appointment-record-print-button"')
        ->set('form.observations', 'Corrigida')
        ->call('save')
        ->assertHasNoErrors();

    expect($appointment->record->fresh()->observations)->toBe('Corrigida')
        ->and($appointment->fresh())
        ->status->toBe(AppointmentStatus::Completed)
        ->attendant_id->not->toBe($user->id);
});

test('the index sends record appointments to the record screen instead of starting them inline', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.index')
        ->assertSeeHtml('data-test="appointment-attend-button"')
        ->assertDontSeeHtml('data-test="appointment-action-start"');
});

test('the full history link shows only when the assisted person has other completed records', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $recordType = AppointmentType::factory()->for($team)->withRecord()->create();
    $person = AssistedPerson::factory()->for($team)->create();
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => $recordType,
        'assisted_person_id' => $person,
    ]);
    $previousRecord = fn (array $attributes) => AppointmentRecord::factory()
        ->for(Appointment::factory()->for($team)->create(['appointment_type_id' => $recordType] + $attributes))
        ->create();

    $previousRecord(['assisted_person_id' => $person, 'status' => AppointmentStatus::Canceled]);
    $previousRecord(['status' => AppointmentStatus::Completed]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertDontSeeHtml('data-test="appointment-record-full-history-link"');

    $previousRecord(['assisted_person_id' => $person, 'status' => AppointmentStatus::Completed]);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSeeHtml('data-test="appointment-record-full-history-link"');
});

test('fluidic remedies keep the order they were picked in', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $apneia = FluidicRemedy::factory()->for($team)->create(['name' => 'Apneia']);
    $calmante = FluidicRemedy::factory()->for($team)->create(['name' => 'Calmante']);
    $vitamina = FluidicRemedy::factory()->for($team)->create(['name' => 'Vitamina D']);
    $pickedOrder = [(string) $vitamina->id, (string) $apneia->id, (string) $calmante->id];

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id)
        ->set('form.fluidicRemedyIds', $pickedOrder)
        ->assertSeeInOrder(['Vitamina D', 'Apneia', 'Calmante'])
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.fluidicRemedyIds', $pickedOrder);
});

test('follow-up dates must come after the appointment day', function (string $field) {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id)
        ->set('form.infiltrationSite', 'Braço')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtHome->value)
        ->set('form.'.$field, $appointment->scheduled_on->toDateString())
        ->call('save')
        ->assertHasErrors(['form.'.$field => 'after_or_equal'])
        ->set('form.'.$field, $appointment->scheduled_on->toDateString().' 23:00')
        ->call('save')
        ->assertHasErrors(['form.'.$field => 'after_or_equal'])
        ->set('form.'.$field, $appointment->scheduled_on->addDay()->toDateString())
        ->call('save')
        ->assertHasNoErrors();
})->with(['infiltrationRemoveAt', 'returnAt']);

test('the mentor is required to save the record', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.observations', 'Sem mentor')
        ->call('complete')
        ->assertHasErrors(['form.mentorId' => 'required'])
        ->assertNoRedirect();

    expect($appointment->record()->exists())->toBeFalse()
        ->and($appointment->fresh()->status)->toBe(AppointmentStatus::InProgress);
});

test('members change a record only up to seven days after the appointment, while owners and admins change any', function (TeamRole $role, string $scheduledOn, bool $isChangeable) {
    $this->travelTo('2026-09-20 19:00:00');
    [, $team] = actingAsTeamMember($role);
    $appointment = Appointment::factory()->for($team)->completed()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'scheduled_on' => $scheduledOn,
    ]);
    AppointmentRecord::factory()->for($appointment)->create(['observations' => 'Anotação', 'mentor_id' => Mentor::factory()->for($team)]);

    $component = Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSeeHtml($isChangeable ? 'data-test="appointment-record-form"' : 'data-test="appointment-record-locked-notice"')
        ->set('form.observations', 'Corrigida')
        ->call('save');

    if ($isChangeable) {
        $component->assertHasNoErrors();
    } else {
        $component->assertForbidden();
    }

    expect($appointment->record->fresh()->observations)->toBe($isChangeable ? 'Corrigida' : 'Anotação');
})->with([
    'member, seven days ago' => [TeamRole::Member, '2026-09-13', true],
    'member, eight days ago' => [TeamRole::Member, '2026-09-12', false],
    'admin, a year ago' => [TeamRole::Admin, '2025-09-20', true],
    'owner, a year ago' => [TeamRole::Owner, '2025-09-20', true],
]);

test('members cannot start attending an appointment older than seven days', function () {
    $this->travelTo('2026-09-20 19:00:00');
    [, $team] = actingAsTeamMember(TeamRole::Member);
    $appointment = Appointment::factory()->for($team)->remote()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'scheduled_on' => '2026-09-12',
    ]);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

test('a pass type is prescribed once in each mode', function (AppointmentMode $secondMode, bool $accepted) {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $passTypeId = (string) PassType::factory()->for($team)->create()->id;

    $this->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id)
        ->call('addPassPrescription')
        ->call('addPassPrescription')
        ->set('form.passPrescriptions.0.pass_type_id', $passTypeId)
        ->set('form.passPrescriptions.0.mode', AppointmentMode::Remote->value)
        ->set('form.passPrescriptions.1.pass_type_id', $passTypeId)
        ->set('form.passPrescriptions.1.mode', $secondMode->value)
        ->call('save');

    $accepted
        ? $component->assertHasNoErrors()
        : $component->assertHasErrors(['form.passPrescriptions.1.pass_type_id'])->assertHasNoErrors(['form.passPrescriptions.0.pass_type_id']);
})->with([
    'twice remotely' => [AppointmentMode::Remote, false],
    'remotely and in person' => [AppointmentMode::InPerson, true],
]);

test('the record opens with a blank pass row, which records no pass and stays on the form', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->inPerson()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $blankRow = ['pass_type_id' => '', 'quantity' => 1, 'mode' => AppointmentMode::InPerson->value, 'dates' => []];

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.passPrescriptions', [$blankRow])
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('form.passPrescriptions', [$blankRow]);

    expect($appointment->record()->sole()->passPrescriptions)->toBeEmpty();
});

test('pass rows left without a pass type are skipped while the others save and keep their errors on their own row', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $passType = PassType::factory()->for($team)->create();

    $this->actingAs($user);
    $user->switchTeam($team);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id)
        ->call('addPassPrescription')
        ->call('addPassPrescription')
        ->set('form.passPrescriptions.0.pass_type_id', (string) $passType->id)
        ->set('form.passPrescriptions.0.mode', AppointmentMode::InPerson->value)
        ->set('form.passPrescriptions.2.pass_type_id', (string) $passType->id)
        ->set('form.passPrescriptions.2.mode', AppointmentMode::Remote->value)
        ->set('form.passPrescriptions.2.quantity', 100)
        ->call('save')
        ->assertHasErrors(['form.passPrescriptions.2.quantity' => 'between'])
        ->assertHasNoErrors(['form.passPrescriptions.1.pass_type_id', 'form.passPrescriptions.2.pass_type_id'])
        ->set('form.passPrescriptions.2.quantity', 4)
        ->call('save')
        ->assertHasNoErrors();

    expect($appointment->record()->sole()->passPrescriptions->map->only(['quantity', 'mode'])->all())->toBe([
        ['quantity' => 1, 'mode' => AppointmentMode::InPerson],
        ['quantity' => 4, 'mode' => AppointmentMode::Remote],
    ]);
});
