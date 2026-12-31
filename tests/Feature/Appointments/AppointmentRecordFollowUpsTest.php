<?php

use App\Enums\AppointmentMode;
use App\Enums\AppointmentStatus;
use App\Enums\InfiltrationRemovalPlace;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\AppointmentRecord;
use App\Models\AppointmentType;
use App\Models\Mentor;
use App\Models\Team;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Open the record screen of an in-progress appointment whose type is attended with a record, with its mentor chosen.
 *
 * @return array{0: Testable, 1: Appointment, 2: Team}
 */
function attendRecordAppointment(array $attributes = []): array
{
    $user = User::factory()->create();
    $team = teamOwnedBy($user);
    $appointment = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'scheduled_on' => '2026-09-20',
        'attendant_id' => $user,
    ] + $attributes);

    test()->actingAs($user);
    $user->switchTeam($team);

    $component = Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id);

    return [$component, $appointment, $team];
}

/**
 * Get the appointments of the team other than the attended one.
 */
function followUpsOf(Appointment $appointment)
{
    return Appointment::query()->where('team_id', $appointment->team_id)->whereKeyNot($appointment->id);
}

beforeEach(function () {
    $this->travelTo('2026-09-20 19:30:00');
});

test('informing the return date schedules the return with the same type and mode by default', function () {
    [$component, $appointment] = attendRecordAppointment(['mode' => AppointmentMode::Remote]);

    $component
        ->assertSet('form.returnAppointmentTypeId', (string) $appointment->appointment_type_id)
        ->set('form.returnAt', '2026-10-11')
        ->call('save')
        ->assertHasNoErrors();

    $return = followUpsOf($appointment)->sole();

    expect($return)
        ->appointment_type_id->toBe($appointment->appointment_type_id)
        ->assisted_person_id->toBe($appointment->assisted_person_id)
        ->mode->toBe(AppointmentMode::Remote)
        ->status->toBe(AppointmentStatus::Scheduled)
        ->creator_id->toBe($appointment->attendant_id)
        ->and($return->scheduled_on->toDateString())->toBe('2026-10-11')
        ->and($appointment->record->return_appointment_id)->toBe($return->id);
});

test('an infiltration removed at the center schedules an in-person removal', function () {
    [$component, $appointment, $team] = attendRecordAppointment(['mode' => AppointmentMode::Remote]);
    $removalType = AppointmentType::factory()->for($team)->create();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->sole())
        ->appointment_type_id->toBe($removalType->id)
        ->mode->toBe(AppointmentMode::InPerson)
        ->scheduled_on->toDateString()->toBe('2026-09-23');
});

test('the removal type is required only when the infiltration is removed at the center', function () {
    [$component] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->set('form.removalAppointmentTypeId', '')
        ->call('save')
        ->assertHasErrors(['form.removalAppointmentTypeId' => 'required'])
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtHome->value)
        ->call('save')
        ->assertHasNoErrors();
});

test('a deleted removal type only blocks the record when the infiltration is removed at the center', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $deletedType = AppointmentType::factory()->for($team)->trashed()->create();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.removalAppointmentTypeId', (string) $deletedType->id)
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->call('save')
        ->assertHasErrors(['form.removalAppointmentTypeId' => 'exists'])
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtHome->value)
        ->call('save')
        ->assertHasNoErrors();

    expect($appointment->record()->exists())->toBeTrue()
        ->and(followUpsOf($appointment)->exists())->toBeFalse();
});

test('saving again updates the follow-ups instead of duplicating them', function () {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.returnAt', '2026-10-11')
        ->call('save')
        ->call('save')
        ->set('form.returnAt', '2026-10-18')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->sole()->scheduled_on->toDateString())->toBe('2026-10-18');
});

test('a remote return starts without a reason for seeking care and keeps the one typed later when the record moves it', function () {
    [$component, $appointment] = attendRecordAppointment(['mode' => AppointmentMode::Remote]);

    $component
        ->set('form.returnAt', '2026-10-11')
        ->call('save')
        ->assertHasNoErrors();

    $return = followUpsOf($appointment)->sole();

    expect($return->reason)->toBeNull();

    $return->update(['reason' => 'Insônia e ansiedade há dois meses']);

    $component
        ->set('form.returnAt', '2026-10-18')
        ->call('save')
        ->assertHasNoErrors();

    expect($return->refresh())
        ->scheduled_on->toDateString()->toBe('2026-10-18')
        ->reason->toBe('Insônia e ansiedade há dois meses');
});

test('a return on a day the assisted person already has that type becomes the appointment already scheduled', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $sameDayOf = fn (string $date): array => [
        'appointment_type_id' => $appointment->appointment_type_id,
        'assisted_person_id' => $appointment->assisted_person_id,
        'scheduled_on' => $date,
    ];
    $alreadyScheduled = Appointment::factory()->for($team)->create($sameDayOf('2026-10-11'));
    $scheduledLater = Appointment::factory()->for($team)->create($sameDayOf('2026-10-18'));

    $component
        ->set('form.returnAt', '2026-10-11')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->count())->toBe(2)
        ->and($appointment->record->return_appointment_id)->toBe($alreadyScheduled->id);

    $component
        ->set('form.returnAt', '2026-10-18')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->pluck('id')->all())->toBe([$scheduledLater->id])
        ->and($appointment->record->fresh()->return_appointment_id)->toBe($scheduledLater->id);
});

test('clearing the return date removes the return still scheduled', function () {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.returnAt', '2026-10-11')
        ->call('save')
        ->set('form.returnAt', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse()
        ->and(followUpsOf($appointment)->onlyTrashed()->count())->toBe(1)
        ->and($appointment->record->fresh())
        ->return_appointment_id->toBeNull()
        ->return_at->toBeNull();
});

test('a record without a return date schedules nothing', function () {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse();
});

test('the return type is required when a return date is informed', function () {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.returnAt', '2026-10-11')
        ->set('form.returnAppointmentTypeId', '')
        ->call('save')
        ->assertHasErrors(['form.returnAppointmentTypeId' => 'required']);

    expect(followUpsOf($appointment)->exists())->toBeFalse();
});

test('an appointment whose type was deleted saves without a return date and asks for the type with one', function () {
    [, $appointment, $team] = attendRecordAppointment();
    $appointment->appointmentType->delete();

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment->fresh()])
        ->assertSet('form.returnAppointmentTypeId', '')
        ->set('form.mentorId', (string) Mentor::factory()->for($team)->create()->id)
        ->set('form.returnAt', '2026-10-11')
        ->call('save')
        ->assertHasErrors(['form.returnAppointmentTypeId' => 'required'])
        ->set('form.returnAt', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($appointment->record()->exists())->toBeTrue()
        ->and(followUpsOf($appointment)->exists())->toBeFalse();
});

test('a record kept with a return date and no return only schedules it once the date changes', function () {
    [, $appointment, $team] = attendRecordAppointment();
    AppointmentRecord::factory()->for($appointment)->create([
        'mentor_id' => Mentor::factory()->for($team),
        'return_at' => '2026-10-11',
        'return_appointment_id' => null,
    ]);

    $component = Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse();

    $component
        ->set('form.returnAt', '2026-10-18')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->sole()->scheduled_on->toDateString())->toBe('2026-10-18');
});

test('a return removed from the schedule does not come back when the record is saved with the same date', function () {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.returnAt', '2026-10-11')
        ->call('save');

    followUpsOf($appointment)->sole()->delete();

    $component
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse()
        ->and($appointment->record->fresh())
        ->return_appointment_id->toBeNull()
        ->return_at->toDateString()->toBe('2026-10-11');
});

test('a follow-up already moved through the queue is left untouched', function () {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.returnAt', '2026-10-11')
        ->call('save');

    $return = followUpsOf($appointment)->sole();
    $return->update(['status' => AppointmentStatus::Canceled]);

    $component
        ->set('form.returnAt', '2026-10-18')
        ->call('save')
        ->set('form.returnAt', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($return->fresh())
        ->trashed()->toBeFalse()
        ->status->toBe(AppointmentStatus::Canceled)
        ->scheduled_on->toDateString()->toBe('2026-10-11');
});

test('an infiltration removed elsewhere keeps its date and place without scheduling anything', function (InfiltrationRemovalPlace $place) {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Perna esquerda')
        ->set('form.infiltrationRemovalPlace', $place->value)
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse()
        ->and($appointment->record)
        ->infiltration_removal_place->toBe($place)
        ->infiltration_remove_at->toDateString()->toBe('2026-09-23');
})->with([
    'at another center' => [InfiltrationRemovalPlace::AnotherCenter],
    'at home' => [InfiltrationRemovalPlace::AtHome],
]);

test('correcting the removal place to elsewhere removes the removal scheduled by mistake', function () {
    [$component, $appointment, $team] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->set('form.removalAppointmentTypeId', (string) AppointmentType::factory()->for($team)->create()->id)
        ->call('save');

    expect(followUpsOf($appointment)->count())->toBe(1);

    $component
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtHome->value)
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse()
        ->and($appointment->record->fresh())
        ->infiltration_removal_appointment_id->toBeNull()
        ->infiltration_remove_at->toDateString()->toBe('2026-09-23');
});

test('an infiltration removed elsewhere is saved without a removal date', function (InfiltrationRemovalPlace $place) {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Perna esquerda')
        ->set('form.infiltrationRemovalPlace', $place->value)
        ->set('form.infiltrationRemoveAt', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($appointment->record->infiltration_remove_at)->toBeNull();
})->with([
    'at another center' => [InfiltrationRemovalPlace::AnotherCenter],
    'at home' => [InfiltrationRemovalPlace::AtHome],
]);

test('a direct infiltration is saved with only its site and schedules nothing', function () {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->assertSet('form.infiltrationRemoveAt', '2026-09-23')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::Direct->value)
        ->assertSet('form.infiltrationRemoveAt', '')
        ->assertDontSeeHtml('data-test="appointment-record-infiltration-remove-at-input"')
        ->assertDontSeeHtml('data-test="appointment-record-schedule-removal-switch"')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse()
        ->and($appointment->record)
        ->infiltration_remove_at->toBeNull()
        ->infiltration_summary->toBe('Braço direito · Infiltração direta');
});

test('an infiltration site typed after choosing a direct infiltration suggests no removal date', function () {
    [$component] = attendRecordAppointment();

    $component
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::Direct->value)
        ->set('form.infiltrationSite', 'Braço direito')
        ->assertSet('form.infiltrationRemoveAt', '')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->assertSet('form.infiltrationRemoveAt', '2026-09-23');
});

test('a removal at the center the team does not keep track of is saved without a type and schedules nothing', function (string $removeAt) {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->set('form.scheduleRemoval', false)
        ->assertSet('form.infiltrationRemoveAt', '')
        ->set('form.infiltrationRemoveAt', $removeAt)
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse()
        ->and($appointment->record)
        ->infiltration_removal_place->toBe(InfiltrationRemovalPlace::AtTheCenter)
        ->infiltration_removal_appointment_id->toBeNull();

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.scheduleRemoval', false)
        ->assertSet('form.infiltrationRemoveAt', $removeAt);
})->with([
    'without a date' => [''],
    'with a date kept only as an indication' => ['2026-09-25'],
]);

test('a removal scheduled at the center requires its date', function () {
    [$component, $appointment, $team] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->set('form.removalAppointmentTypeId', (string) AppointmentType::factory()->for($team)->create()->id)
        ->set('form.infiltrationRemoveAt', '')
        ->call('save')
        ->assertHasErrors(['form.infiltrationRemoveAt' => 'required']);

    expect($appointment->record()->exists())->toBeFalse();
});

test('a record that no longer wants its removal scheduled takes it off the schedule', function (string $field, mixed $value) {
    [$component, $appointment, $team] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->set('form.removalAppointmentTypeId', (string) AppointmentType::factory()->for($team)->create()->id)
        ->call('save');

    expect(followUpsOf($appointment)->count())->toBe(1);

    $component
        ->set($field, $value)
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse()
        ->and($appointment->record->fresh()->infiltration_removal_appointment_id)->toBeNull();
})->with([
    'the infiltration was direct' => ['form.infiltrationRemovalPlace', InfiltrationRemovalPlace::Direct->value],
    'the center does not keep track of it' => ['form.scheduleRemoval', false],
]);

test('the removal type is learned from the last removal the team scheduled', function () {
    [$first, $appointment, $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->create();

    $first
        ->assertSet('form.removalAppointmentTypeId', '')
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->call('save');

    $next = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => $appointment->appointment_type_id,
        'scheduled_on' => '2026-09-20',
    ]);

    Livewire::test('pages::appointments.attend', ['appointment' => $next])
        ->assertSet('form.removalAppointmentTypeId', (string) $removalType->id);
});

test('the return date shows how many appointments of the return type it already has and the places left', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $appointment->appointmentType->update(['name' => 'Tratamento de Cura', 'daily_limit' => 3]);
    $returnType = ['appointment_type_id' => $appointment->appointment_type_id];

    Appointment::factory()->for($team)->count(2)->create($returnType + ['scheduled_on' => '2026-10-11']);
    Appointment::factory()->for($team)->canceled()->create($returnType + ['scheduled_on' => '2026-10-11']);
    Appointment::factory()->for($team)->create(['scheduled_on' => '2026-10-11', 'appointment_type_id' => AppointmentType::factory()->for($team)]);
    Appointment::factory()->create(['scheduled_on' => '2026-10-11']);
    Appointment::factory()->for($team)->create($returnType + ['scheduled_on' => '2026-10-12']);

    $component
        ->assertDontSeeHtml('data-test="appointment-record-return-day-occupancy"')
        ->set('form.returnAt', '2026-10-11')
        ->assertSeeHtml('data-test="appointment-record-return-day-occupancy"')
        ->assertSee('2 agendamentos de Tratamento de Cura em 11/10/2026')
        ->assertSee('1 vaga')
        ->assertDontSeeHtml('data-test="appointment-record-return-day-full"');
});

test('the return already scheduled by the record does not take a place on its date', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    Appointment::factory()->for($team)->create(['appointment_type_id' => $appointment->appointment_type_id, 'scheduled_on' => '2026-10-11']);

    $component
        ->set('form.returnAt', '2026-10-11')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->count())->toBe(2)
        ->and($component->instance()->returnDayOccupancy['count'])->toBe(1);
});

test('the return shortcuts count the days from the appointment', function () {
    [$component] = attendRecordAppointment();

    $component
        ->call('setReturnInDays', 30)
        ->assertSet('form.returnAt', '2026-10-20')
        ->call('setReturnInDays', 15)
        ->assertSet('form.returnAt', '2026-10-05');
});

test('a return date that reached the daily limit warns but still schedules the return', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $appointment->appointmentType->update(['name' => 'Tratamento de Cura', 'daily_limit' => 1]);
    Appointment::factory()->for($team)->create(['appointment_type_id' => $appointment->appointment_type_id, 'scheduled_on' => '2026-10-11']);

    $component
        ->set('form.returnAt', '2026-10-12')
        ->assertSee('Nenhum agendamento de Tratamento de Cura em 12/10/2026')
        ->assertDontSeeHtml('data-test="appointment-record-return-day-full"')
        ->set('form.returnAt', '2026-10-11')
        ->assertSeeHtml('data-test="appointment-record-return-day-full"')
        ->assertSee('Limite atingido: já existem 1 de 1 agendamentos de Tratamento de Cura em 11/10/2026.')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->where('scheduled_on', '>=', '2026-10-11')->count())->toBe(2);
});

test('choosing another return type counts the appointments of that type, without places when it has no limit', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $appointment->appointmentType->update(['daily_limit' => 1]);
    $otherType = AppointmentType::factory()->for($team)->create(['name' => 'Hidroterapia']);
    Appointment::factory()->for($team)->create(['appointment_type_id' => $appointment->appointment_type_id, 'scheduled_on' => '2026-10-11']);
    Appointment::factory()->for($team)->count(2)->create(['appointment_type_id' => $otherType->id, 'scheduled_on' => '2026-10-11']);

    $component
        ->set('form.returnAt', '2026-10-11')
        ->set('form.returnAppointmentTypeId', (string) $otherType->id)
        ->assertSee('2 agendamentos de Hidroterapia em 11/10/2026')
        ->assertDontSee('vaga')
        ->assertDontSeeHtml('data-test="appointment-record-return-day-full"');
});

test('a return on a weekday its type does not take place warns but is still scheduled', function () {
    [$component, $appointment] = attendRecordAppointment();
    $appointment->appointmentType->update(['name' => 'Tratamento de cura', 'weekdays' => [Weekday::Monday, Weekday::Wednesday]]);

    $component
        ->set('form.returnAt', '2026-09-30')
        ->assertDontSeeHtml('data-test="appointment-record-return-day-not-offered"')
        ->set('form.returnAt', '2026-10-01')
        ->assertSeeHtml('data-test="appointment-record-return-day-not-offered"')
        ->assertSee('Tratamento de cura acontece somente em segundas-feiras e quartas-feiras.')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->sole()->scheduled_on->toDateString())->toBe('2026-10-01');
});

test('an infiltration removal at the center on a weekday its type does not take place warns but is still scheduled', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->onWeekdays(Weekday::Wednesday, Weekday::Friday)->create(['name' => 'Retirada de infiltração']);

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.infiltrationRemoveAt', '2026-09-24')
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtHome->value)
        ->assertDontSeeHtml('data-test="appointment-record-removal-day-not-offered"')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->assertSeeHtml('data-test="appointment-record-removal-day-not-offered"')
        ->assertSee('Retirada de infiltração acontece somente em quartas-feiras e sextas-feiras.')
        ->set('form.infiltrationRemoveAt', '2026-09-23')
        ->assertDontSeeHtml('data-test="appointment-record-removal-day-not-offered"')
        ->set('form.infiltrationRemoveAt', '2026-09-24')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->sole()->scheduled_on->toDateString())->toBe('2026-09-24');
});

test('the return shortcuts and the removal date move to the next day their type takes place', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $appointment->appointmentType->update(['weekdays' => [Weekday::Monday, Weekday::Wednesday]]);
    $removalType = AppointmentType::factory()->for($team)->onWeekdays(Weekday::Thursday)->create();

    $component
        ->call('setReturnInDays', 20)
        ->assertSet('form.returnAt', '2026-10-12')
        ->call('setReturnInDays', 30)
        ->assertSet('form.returnAt', '2026-10-21')
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.infiltrationSite', 'Braço direito')
        ->assertSet('form.infiltrationRemoveAt', '2026-09-24');
});

test('the removal date is the first day after the appointment on which its type takes place', function (string $scheduledOn, string $removeAt) {
    [$component, $appointment, $team] = attendRecordAppointment();
    $appointment->update(['scheduled_on' => $scheduledOn]);
    $removalType = AppointmentType::factory()->for($team)->onWeekdays(Weekday::Wednesday, Weekday::Friday)->create();

    $component
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.infiltrationSite', 'Braço')
        ->assertSet('form.infiltrationRemoveAt', $removeAt);
})->with([
    'on a Monday' => ['2026-11-30', '2026-12-02'],
    'on a Wednesday' => ['2026-12-02', '2026-12-04'],
    'on a Friday' => ['2026-12-04', '2026-12-09'],
]);

test('the removal time follows the time its type has for the chosen day at the center, and is saved with the day', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->onWeekdays(Weekday::Wednesday, Weekday::Friday)
        ->startingAt([Weekday::Wednesday->value => '18:30', Weekday::Friday->value => '18:00'])->create();
    $otherType = AppointmentType::factory()->for($team)->create();

    $component
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.infiltrationSite', 'Braço direito')
        ->assertSet('form.infiltrationRemoveAt', '2026-09-23')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->assertSet('form.infiltrationRemoveAt', '2026-09-23 18:30')
        ->set('form.infiltrationRemoveAt', '2026-09-25 18:30')
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25 18:00')
        ->set('form.infiltrationRemoveAt', '2026-09-24 18:00')
        ->assertSet('form.infiltrationRemoveAt', '2026-09-24')
        ->set('form.infiltrationRemoveAt', '2026-09-25')
        ->set('form.removalAppointmentTypeId', (string) $otherType->id)
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25')
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25 18:00')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtHome->value)
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->call('save')
        ->assertHasNoErrors();

    expect($appointment->record->infiltration_remove_at->format('Y-m-d H:i'))->toBe('2026-09-25 18:00')
        ->and(followUpsOf($appointment)->sole()->scheduled_on->toDateString())->toBe('2026-09-25');
});

test('a follow-up time chosen on the same day, or typed by hand, is kept', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->startingAt([Weekday::Wednesday->value => '18:30', Weekday::Friday->value => '18:00'])->create();

    $component
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.infiltrationRemovalPlace', InfiltrationRemovalPlace::AtTheCenter->value)
        ->assertSet('form.infiltrationRemoveAt', '2026-09-23 18:30')
        ->set('form.infiltrationRemoveAt', '2026-09-23 18:00')
        ->assertSet('form.infiltrationRemoveAt', '2026-09-23 18:00')
        ->set('form.infiltrationRemoveAt', '2026-09-23 17:45')
        ->set('form.infiltrationRemoveAt', '2026-09-25 17:45')
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25 17:45');
});

test('the return time follows the time the return type has for the chosen day', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $appointment->appointmentType->update(['weekday_times' => [Weekday::Monday->value => '19:15', Weekday::Wednesday->value => '19:15']]);
    $otherType = AppointmentType::factory()->for($team)->startingAt([Weekday::Monday->value => '08:00'])->create();

    $component
        ->call('setReturnInDays', 15)
        ->assertSet('form.returnAt', '2026-10-05 19:15')
        ->set('form.returnAppointmentTypeId', (string) $otherType->id)
        ->assertSet('form.returnAt', '2026-10-05 08:00')
        ->set('form.returnAppointmentTypeId', (string) $appointment->appointment_type_id)
        ->set('form.returnAt', '2026-10-06 19:15')
        ->assertSet('form.returnAt', '2026-10-06')
        ->set('form.returnAt', '2026-10-07')
        ->assertSet('form.returnAt', '2026-10-07 19:15')
        ->call('createAppointmentType', 'Tratamento sem horário', 'returnAppointmentTypeId')
        ->assertSet('form.returnAt', '2026-10-07')
        ->set('form.returnAppointmentTypeId', (string) $appointment->appointment_type_id)
        ->assertSet('form.returnAt', '2026-10-07 19:15')
        ->call('save')
        ->assertHasNoErrors();

    expect($appointment->record->return_at->format('Y-m-d H:i'))->toBe('2026-10-07 19:15')
        ->and($appointment->record->return_summary)->toBe('07/10/2026 às 19:15');
});

test('changing only the time of a return removed from the schedule does not schedule it again', function () {
    [$component, $appointment] = attendRecordAppointment();

    $component->set('form.returnAt', '2026-10-07 19:00')->call('save')->assertHasNoErrors();
    followUpsOf($appointment)->sole()->delete();

    $component->set('form.returnAt', '2026-10-07 19:30')->call('save')->assertHasNoErrors();

    expect(followUpsOf($appointment)->count())->toBe(0)
        ->and($appointment->record->fresh()->return_at->format('H:i'))->toBe('19:30');
});

test('a follow-up at midnight has no time and a malformed one is rejected', function () {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.returnAt', '2026-10-07 25:00')
        ->call('save')
        ->assertHasErrors(['form.returnAt' => 'date_format'])
        ->set('form.returnAt', '2026-10-07')
        ->call('save')
        ->assertHasNoErrors();

    $record = $appointment->record;

    expect($record->return_at->format('Y-m-d H:i'))->toBe('2026-10-07 00:00')
        ->and($record->return_summary)->toBe('07/10/2026');

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment->fresh()])
        ->assertSet('form.returnAt', '2026-10-07');
});

test('the record lists the times beside the calendar of its follow-ups only', function () {
    [$component] = attendRecordAppointment();

    $component
        ->set('form.returnAt', '2026-10-07')
        ->assertSeeHtml('data-test="calendar-time"')
        ->assertSeeHtml('99/99/9999 99:99');
});
