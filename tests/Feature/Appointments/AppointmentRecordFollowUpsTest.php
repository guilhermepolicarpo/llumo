<?php

use App\Enums\AppointmentMode;
use App\Enums\AppointmentStatus;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\AppointmentRecord;
use App\Models\AppointmentType;
use App\Models\Mentor;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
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

test('an infiltration schedules an in-person removal by default', function () {
    [$component, $appointment, $team] = attendRecordAppointment(['mode' => AppointmentMode::Remote]);
    $removalType = AppointmentType::factory()->for($team)->create();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->sole())
        ->appointment_type_id->toBe($removalType->id)
        ->mode->toBe(AppointmentMode::InPerson)
        ->scheduled_on->toDateString()->toBe('2026-09-23');
});

test('the removal type is required only when the removal is scheduled', function () {
    [$component] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.removalAppointmentTypeId', '')
        ->call('save')
        ->assertHasErrors(['form.removalAppointmentTypeId' => 'required'])
        ->set('form.scheduleRemoval', false)
        ->call('save')
        ->assertHasNoErrors();
});

test('a deleted removal type only blocks the record when the removal is scheduled', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $deletedType = AppointmentType::factory()->for($team)->trashed()->create();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.removalAppointmentTypeId', (string) $deletedType->id)
        ->call('save')
        ->assertHasErrors(['form.removalAppointmentTypeId' => 'exists'])
        ->set('form.scheduleRemoval', false)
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

test('an infiltration with nothing to schedule is saved without a type and schedules nothing', function (string $removeAt) {
    [$component, $appointment] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.scheduleRemoval', false)
        ->assertSet('form.infiltrationRemoveAt', '')
        ->set('form.infiltrationRemoveAt', $removeAt)
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse()
        ->and($appointment->record)
        ->infiltration_site->toBe('Braço direito')
        ->infiltration_removal_appointment_id->toBeNull();

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.scheduleRemoval', false)
        ->assertSet('form.infiltrationRemoveAt', $removeAt);
})->with([
    'without a date' => [''],
    'with a date kept only as an indication' => ['2026-09-25'],
]);

test('a scheduled removal requires its date', function () {
    [$component, $appointment, $team] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.removalAppointmentTypeId', (string) AppointmentType::factory()->for($team)->create()->id)
        ->set('form.infiltrationRemoveAt', '')
        ->call('save')
        ->assertHasErrors(['form.infiltrationRemoveAt' => 'required']);

    expect($appointment->record()->exists())->toBeFalse();
});

test('a record that no longer wants its removal scheduled takes it off the schedule', function () {
    [$component, $appointment, $team] = attendRecordAppointment();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.removalAppointmentTypeId', (string) AppointmentType::factory()->for($team)->create()->id)
        ->call('save');

    expect(followUpsOf($appointment)->count())->toBe(1);

    $component
        ->set('form.scheduleRemoval', false)
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->exists())->toBeFalse()
        ->and($appointment->record->fresh()->infiltration_removal_appointment_id)->toBeNull();
});

test('saving a record again keeps the infiltration removal it already scheduled', function () {
    [, $appointment, $team] = attendRecordAppointment();
    $removal = Appointment::factory()->for($team)->create(['assisted_person_id' => $appointment->assisted_person_id, 'scheduled_on' => '2026-09-23']);
    AppointmentRecord::factory()->for($appointment)->create([
        'mentor_id' => Mentor::factory()->for($team),
        'infiltration_site' => 'Braço direito',
        'infiltration_remove_at' => '2026-09-23',
        'infiltration_removal_appointment_id' => $removal,
    ]);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.scheduleRemoval', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->sole()->id)->toBe($removal->id)
        ->and($appointment->record->fresh()->infiltration_removal_appointment_id)->toBe($removal->id);
});

test('the records that told where the infiltration is removed lose only the place, and just the ones at the center schedule it', function (array $attributes, bool $schedulesRemoval) {
    $addSwitch = require database_path('migrations/2026_12_31_162451_add_schedule_infiltration_removal_to_appointment_records_table.php');
    $dropPlace = require database_path('migrations/2026_12_31_170515_drop_infiltration_removal_place_from_appointment_records_table.php');
    $dropPlace->down();
    $addSwitch->down();
    $recordId = DB::table('appointment_records')->insertGetId(['appointment_id' => Appointment::factory()->create()->id, ...$attributes]);
    $before = (array) DB::table('appointment_records')->find($recordId);

    $addSwitch->up();
    $dropPlace->up();

    expect((array) DB::table('appointment_records')->find($recordId))
        ->toEqual([...Arr::except($before, 'infiltration_removal_place'), 'schedule_infiltration_removal' => (int) $schedulesRemoval])
        ->and(Appointment::query()->count())->toBe(1);
})->with([
    'removed at the center' => [['infiltration_site' => 'Braço', 'infiltration_remove_at' => '2026-09-23', 'infiltration_removal_place' => 'at_the_center'], true],
    'removed at another center' => [['infiltration_site' => 'Braço', 'infiltration_remove_at' => '2026-09-23', 'infiltration_removal_place' => 'another_center'], false],
    'removed at home' => [['infiltration_site' => 'Braço', 'infiltration_remove_at' => '2026-09-23', 'infiltration_removal_place' => 'at_home'], false],
    'a removal date without a place' => [['infiltration_remove_at' => '2026-09-23'], false],
    'no infiltration' => [[], true],
]);

test('rolling the removal migrations back and running them again keeps which removals are scheduled', function (array $attributes) {
    $addSwitch = require database_path('migrations/2026_12_31_162451_add_schedule_infiltration_removal_to_appointment_records_table.php');
    $dropPlace = require database_path('migrations/2026_12_31_170515_drop_infiltration_removal_place_from_appointment_records_table.php');
    $record = AppointmentRecord::factory()->create($attributes);
    $before = (array) DB::table('appointment_records')->find($record->id);

    $dropPlace->down();
    $addSwitch->down();
    $addSwitch->up();
    $dropPlace->up();

    expect((array) DB::table('appointment_records')->find($record->id))->toEqual($before);
})->with([
    'scheduled' => [['infiltration_site' => 'Braço', 'infiltration_remove_at' => '2026-09-23', 'schedule_infiltration_removal' => true]],
    'not scheduled' => [['infiltration_site' => 'Braço', 'schedule_infiltration_removal' => false]],
    'no infiltration' => [['schedule_infiltration_removal' => true]],
]);

test('turning the removal off by mistake and on again gives back the date and time it had', function () {
    [, $appointment, $team] = attendRecordAppointment();
    $removal = Appointment::factory()->for($team)->create(['assisted_person_id' => $appointment->assisted_person_id, 'scheduled_on' => '2026-09-25']);
    AppointmentRecord::factory()->for($appointment)->create([
        'mentor_id' => Mentor::factory()->for($team),
        'infiltration_site' => 'Braço direito',
        'infiltration_remove_at' => '2026-09-25 17:00',
        'infiltration_removal_appointment_id' => $removal,
        'updated_at' => now()->subMinute(),
    ]);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.scheduleRemoval', false)
        ->assertSet('form.infiltrationRemoveAt', '')
        ->call('saveDraft');

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.scheduleRemoval', false)
        ->set('form.scheduleRemoval', true)
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25 17:00')
        ->call('save')
        ->assertHasNoErrors();

    expect($appointment->record->fresh()->infiltration_remove_at->format('Y-m-d H:i'))->toBe('2026-09-25 17:00')
        ->and(followUpsOf($appointment)->sole())
        ->id->toBe($removal->id)
        ->scheduled_on->toDateString()->toBe('2026-09-25');
});

test('a date chosen while the removal is off takes the time of its type once it is turned on', function () {
    [$component, , $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->startingAt([Weekday::Friday->value => '18:00'])->create();

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.scheduleRemoval', false)
        ->set('form.infiltrationRemoveAt', '2026-09-25')
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25')
        ->set('form.scheduleRemoval', true)
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25 18:00');
});

test('the removal type is learned from the last removal the team scheduled', function () {
    [$first, $appointment, $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->create();

    $first
        ->assertSet('form.removalAppointmentTypeId', '')
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->call('save');

    $next = Appointment::factory()->for($team)->inProgress()->create([
        'appointment_type_id' => $appointment->appointment_type_id,
        'scheduled_on' => '2026-09-20',
    ]);

    Livewire::test('pages::appointments.attend', ['appointment' => $next])
        ->assertSet('form.removalAppointmentTypeId', (string) $removalType->id);
});

test('a new record starts with the removal turned off once the center stops scheduling them', function (array $choices, bool $schedulesRemoval) {
    [, $appointment, $team] = attendRecordAppointment();

    foreach ($choices as $choice) {
        AppointmentRecord::factory()->for(Appointment::factory()->for($team))->create(['infiltration_site' => 'Braço', 'schedule_infiltration_removal' => $choice]);
    }

    AppointmentRecord::factory()->for(Appointment::factory()->for($team))->create(['schedule_infiltration_removal' => true]);
    AppointmentRecord::factory()->create(['infiltration_site' => 'Braço', 'schedule_infiltration_removal' => true]);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.scheduleRemoval', $schedulesRemoval);
})->with([
    'no infiltration yet' => [[], true],
    'fewer than five turned off' => [[false, false, false, false], true],
    'the last five turned off' => [[true, false, false, false, false, false], false],
    'one of the last five turned on' => [[false, false, true, false, false], true],
]);

test('a saved record keeps its removal turned on in a center that usually turns it off', function () {
    [, $appointment, $team] = attendRecordAppointment();
    AppointmentRecord::factory()->for($appointment)->create(['infiltration_site' => 'Braço', 'infiltration_remove_at' => '2026-09-23']);

    AppointmentRecord::factory()->count(AppointmentRecord::UNSCHEDULED_REMOVALS_TO_TURN_OFF)->create([
        'appointment_id' => Appointment::factory()->for($team),
        'infiltration_site' => 'Braço',
        'schedule_infiltration_removal' => false,
    ]);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.scheduleRemoval', true);
});

test('a saved record without an infiltration starts with the removal as the center usually leaves it', function () {
    [, $appointment, $team] = attendRecordAppointment();
    AppointmentRecord::factory()->for($appointment)->create(['schedule_infiltration_removal' => true]);

    AppointmentRecord::factory()->count(AppointmentRecord::UNSCHEDULED_REMOVALS_TO_TURN_OFF)->create([
        'appointment_id' => Appointment::factory()->for($team),
        'infiltration_site' => 'Braço',
        'schedule_infiltration_removal' => false,
    ]);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->assertSet('form.scheduleRemoval', false)
        ->set('form.infiltrationSite', 'Braço direito')
        ->assertSet('form.infiltrationRemoveAt', '');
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

test('an infiltration removal on a weekday its type does not take place warns but is still scheduled', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->onWeekdays(Weekday::Wednesday, Weekday::Friday)->create(['name' => 'Retirada de infiltração']);

    $component
        ->set('form.infiltrationSite', 'Braço direito')
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.scheduleRemoval', false)
        ->set('form.infiltrationRemoveAt', '2026-09-24')
        ->assertDontSeeHtml('data-test="appointment-record-removal-day-not-offered"')
        ->set('form.scheduleRemoval', true)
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

test('the removal time follows the time its type has for the chosen day, and is saved with the day', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->onWeekdays(Weekday::Wednesday, Weekday::Friday)
        ->startingAt([Weekday::Wednesday->value => '18:30', Weekday::Friday->value => '18:00'])->create();
    $otherType = AppointmentType::factory()->for($team)->create();

    $component
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.infiltrationSite', 'Braço direito')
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
        ->set('form.scheduleRemoval', false)
        ->assertSet('form.infiltrationRemoveAt', '')
        ->set('form.scheduleRemoval', true)
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25 18:00')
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

test('on an exclusive day a follow-up without a record can be scheduled but one with a record cannot', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-09-30')->exclusive()->create();
    $removalType = AppointmentType::factory()->for($team)->create();

    $component
        ->set('form.infiltrationSite', 'Braço')
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.infiltrationRemoveAt', '2026-09-30 18:30')
        ->set('form.returnAt', '2026-09-30')
        ->assertDontSeeHtml('data-test="appointment-record-removal-day-blocked"')
        ->assertSeeHtml('data-test="appointment-record-return-day-blocked"')
        ->call('save')
        ->assertHasNoErrors('form.infiltrationRemoveAt')
        ->assertHasErrors('form.returnAt')
        ->set('form.returnAt', '2026-10-01')
        ->call('save')
        ->assertHasNoErrors();

    expect(followUpsOf($appointment)->orderBy('scheduled_on')->get()->map(fn (Appointment $followUp) => $followUp->scheduled_on->toDateString())->all())
        ->toBe(['2026-09-30', '2026-10-01']);
});

test('the removal is only held to the calendar of its type while it is scheduled', function () {
    [$component, , $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->withCalendar('2026-10-02')->create();

    $component
        ->set('form.infiltrationSite', 'Braço')
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.infiltrationRemoveAt', '2026-09-30')
        ->assertSeeHtml('data-test="appointment-record-removal-day-blocked"')
        ->call('save')
        ->assertHasErrors('form.infiltrationRemoveAt')
        ->set('form.scheduleRemoval', false)
        ->set('form.infiltrationRemoveAt', '2026-09-30')
        ->call('save')
        ->assertHasNoErrors();
});

test('a return already scheduled stays on a day made exclusive afterwards when the record is saved again', function () {
    [$component, $appointment, $team] = attendRecordAppointment();
    $component->set('form.returnAt', '2026-09-30')->call('save')->assertHasNoErrors();
    AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-09-30', '2026-10-07')->exclusive()->create();

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment->fresh()])
        ->set('form.observations', 'Melhorou.')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment->fresh()])
        ->set('form.returnAt', '2026-10-07')
        ->call('save')
        ->assertHasErrors('form.returnAt');

    expect(followUpsOf($appointment)->sole()->scheduled_on->toDateString())->toBe('2026-09-30');
});

test('the suggested follow-up dates follow the calendar of their type and skip only the days it cannot share', function () {
    [$component, , $team] = attendRecordAppointment();
    $removalType = AppointmentType::factory()->for($team)->withCalendar('2026-10-02', '2026-09-25')->create();
    AppointmentType::factory()->for($team)->withCalendar('2026-10-05')->exclusive()->create();
    AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-10-06')->create();

    $component
        ->set('form.removalAppointmentTypeId', (string) $removalType->id)
        ->set('form.infiltrationSite', 'Braço')
        ->assertSet('form.infiltrationRemoveAt', '2026-09-25')
        ->call('setReturnInDays', 15)
        ->assertSet('form.returnAt', '2026-10-06');
});
