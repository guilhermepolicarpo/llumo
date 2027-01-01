<?php

use App\Enums\TeamRole;
use App\Enums\Weekday;
use App\Models\AppointmentType;
use App\Models\AppointmentTypeDate;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('admins can create, edit and delete appointment types', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);

    $component = Livewire::test('pages::catalogs.appointment-types')
        ->set('form.name', '  Desobsessão  ')
        ->set('form.requiresRecord', true)
        ->set('form.dailyLimit', '20')
        ->call('saveAppointmentType')
        ->assertHasNoErrors();

    $appointmentType = $team->appointmentTypes()->sole();

    expect($appointmentType)
        ->name->toBe('Desobsessão')
        ->requires_record->toBeTrue()
        ->daily_limit->toBe(20);

    $component
        ->call('editAppointmentType', $appointmentType->id)
        ->assertSet('form.name', 'Desobsessão')
        ->assertSet('form.requiresRecord', true)
        ->assertSet('form.dailyLimit', '20')
        ->set('form.name', 'Desobsessão coletiva')
        ->set('form.requiresRecord', false)
        ->set('form.dailyLimit', '')
        ->call('saveAppointmentType')
        ->assertHasNoErrors();

    expect($appointmentType->fresh())
        ->name->toBe('Desobsessão coletiva')
        ->requires_record->toBeFalse()
        ->daily_limit->toBeNull();

    $component
        ->call('confirmDeleteAppointmentType', $appointmentType->id)
        ->call('deleteAppointmentType');

    $this->assertSoftDeleted($appointmentType);
});

test('appointment type names must be unique within the team, except for the type being edited', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $existing = AppointmentType::factory()->for($team)->create(['name' => 'Passe']);
    $other = AppointmentType::factory()->for($team)->create(['name' => 'Palestra']);

    Livewire::test('pages::catalogs.appointment-types')
        ->call('editAppointmentType', $other->id)
        ->set('form.name', 'Passe')
        ->call('saveAppointmentType')
        ->assertHasErrors(['form.name' => 'unique'])
        ->call('editAppointmentType', $existing->id)
        ->set('form.dailyLimit', '1000')
        ->call('saveAppointmentType')
        ->assertHasErrors(['form.dailyLimit' => 'between'])
        ->set('form.dailyLimit', '10')
        ->call('saveAppointmentType')
        ->assertHasNoErrors();

    expect($existing->fresh()->daily_limit)->toBe(10)
        ->and($other->fresh()->name)->toBe('Palestra');
});

test('admins can restrict an appointment type to the weekdays it takes place', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);

    $component = Livewire::test('pages::catalogs.appointment-types')
        ->set('form.name', 'Tratamento de cura')
        ->set('form.schedule', 'weekdays')
        ->set('form.weekdays', ['3', '1'])
        ->call('saveAppointmentType')
        ->assertHasNoErrors()
        ->assertSee('Seg, Qua');

    $appointmentType = $team->appointmentTypes()->sole();

    expect($appointmentType->weekdays->all())->toBe([Weekday::Monday, Weekday::Wednesday]);

    $component
        ->call('editAppointmentType', $appointmentType->id)
        ->assertSet('form.schedule', 'weekdays')
        ->assertSet('form.weekdays', ['1', '3'])
        ->set('form.weekdays', ['8'])
        ->call('saveAppointmentType')
        ->assertHasErrors('form.weekdays.0')
        ->set('form.weekdays', [])
        ->call('saveAppointmentType')
        ->assertHasErrors('form.weekdays')
        ->set('form.schedule', 'any_day')
        ->call('saveAppointmentType')
        ->assertHasNoErrors()
        ->assertSee('Qualquer dia');

    expect($appointmentType->fresh()->weekdays)->toBeNull();
});

test('admins set the time the assisted person must be at the center on each weekday of a type', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);

    $component = Livewire::test('pages::catalogs.appointment-types')
        ->set('form.name', 'Retirada de infiltração')
        ->set('form.schedule', 'weekdays')
        ->set('form.weekdays', ['3', '5'])
        ->set('form.weekdayTimes.3', '18:30')
        ->set('form.weekdayTimes.5', '18:00')
        ->set('form.weekdayTimes.1', '07:00')
        ->call('saveAppointmentType')
        ->assertHasNoErrors()
        ->assertSee('Qua 18:30, Sex 18:00');

    $appointmentType = $team->appointmentTypes()->sole();

    expect($appointmentType->weekday_times)->toBe([3 => '18:30', 5 => '18:00']);

    $component
        ->call('editAppointmentType', $appointmentType->id)
        ->assertSet('form.weekdayTimes.3', '18:30')
        ->set('form.weekdayTimes.5', '25:00')
        ->call('saveAppointmentType')
        ->assertHasErrors('form.weekdayTimes.5')
        ->set('form.weekdayTimes.5', '')
        ->call('saveAppointmentType')
        ->assertHasNoErrors()
        ->assertSee('Qua 18:30, Sex');

    expect($appointmentType->fresh()->weekday_times)->toBe([3 => '18:30']);
});

test('admins make a type follow a calendar with the day to itself, which another schedule drops while keeping its dates', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);

    $component = Livewire::test('pages::catalogs.appointment-types')
        ->set('form.name', 'Intervenção Espiritual')
        ->set('form.schedule', 'calendar')
        ->set('form.exclusiveDay', true)
        ->set('form.weekdays', ['1'])
        ->set('form.weekdayTimes.3', '19:00')
        ->call('saveAppointmentType')
        ->assertHasNoErrors()
        ->assertSee(['Datas do calendário', 'Dia exclusivo']);

    $appointmentType = $team->appointmentTypes()->sole();
    $appointmentType->dates()->create(['date' => today()->addWeek()->toDateString()]);

    expect($appointmentType)
        ->uses_calendar->toBeTrue()
        ->exclusive_day->toBeTrue()
        ->weekdays->toBeNull()
        ->weekday_times->toBe([3 => '19:00']);

    $component
        ->call('editAppointmentType', $appointmentType->id)
        ->assertSet('form.schedule', 'calendar')
        ->assertSet('form.exclusiveDay', true)
        ->set('form.schedule', 'any_day')
        ->call('saveAppointmentType')
        ->assertHasNoErrors();

    expect($appointmentType->fresh())
        ->uses_calendar->toBeFalse()
        ->exclusive_day->toBeFalse()
        ->weekday_times->toBeNull()
        ->and($appointmentType->dates()->count())->toBe(1);
});

test('a type cannot be changed into one that clashes with another on a shared upcoming date', function (array $type, array $other, array $changes, bool $clashes) {
    $this->travelTo('2027-01-04');
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $appointmentType = AppointmentType::factory()->for($team)->withCalendar('2027-01-06')->create($type);
    AppointmentType::factory()->for($team)->withCalendar('2026-12-30', '2027-01-06')->create(['name' => 'HP', ...$other]);

    $component = Livewire::test('pages::catalogs.appointment-types')
        ->call('editAppointmentType', $appointmentType->id)
        ->set($changes)
        ->call('saveAppointmentType');

    $clashes
        ? $component->assertHasErrors('form.schedule')->assertSee('HP também acontece em 06/01/2027')
        : $component->assertHasNoErrors();
})->with([
    'made exclusive beside a type with a record' => [[], ['requires_record' => true], ['form.exclusiveDay' => true], true],
    'made exclusive beside a type without a record' => [[], [], ['form.exclusiveDay' => true], false],
    'given a record beside an exclusive type' => [[], ['exclusive_day' => true], ['form.requiresRecord' => true], true],
    'put back on its calendar beside an exclusive type' => [['uses_calendar' => false, 'requires_record' => true], ['exclusive_day' => true], ['form.schedule' => 'calendar'], false],
    'beside a type that stopped using its calendar' => [[], ['requires_record' => true, 'uses_calendar' => false], ['form.exclusiveDay' => true], false],
]);

test('a type that goes back to its calendar loses only the dates since given to a type it clashes with', function () {
    $this->travelTo('2027-01-04');
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $intervention = AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-12-30', '2027-01-06', '2027-01-13')->create(['uses_calendar' => false]);
    $hp = AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-12-30', '2027-01-06')->create();
    $removal = AppointmentType::factory()->for($team)->withCalendar('2027-01-13')->create();

    Livewire::test('pages::catalogs.appointment-types')
        ->call('editAppointmentType', $intervention->id)
        ->set('form.schedule', 'calendar')
        ->set('form.exclusiveDay', true)
        ->call('saveAppointmentType')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_contains($params['slots']['text'], '1 data guardada foi retirada'));

    $datesOf = fn (AppointmentType $type): array => $type->dates()->orderBy('date')->get()->map(fn (AppointmentTypeDate $date): string => $date->date->toDateString())->all();

    expect($datesOf($intervention))->toBe(['2026-12-30', '2027-01-13'])
        ->and($datesOf($hp))->toBe(['2026-12-30', '2027-01-06'])
        ->and($datesOf($removal))->toBe(['2027-01-13']);
});

test('members cannot open the appointment types', function () {
    actingAsTeamMember(TeamRole::Member);

    Livewire::test('pages::catalogs.appointment-types')->assertForbidden();
});

test('appointment types of another team cannot be edited', function () {
    actingAsTeamMember(TeamRole::Owner);
    $foreignType = AppointmentType::factory()->for(teamOwnedBy(User::factory()->create()))->create();

    Livewire::test('pages::catalogs.appointment-types')
        ->call('editAppointmentType', $foreignType->id)
        ->assertNotFound();
});

test('closing the appointment type flyout clears the form so it opens empty for a new type', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $appointmentType = AppointmentType::factory()->for($team)->create(['name' => 'Passe']);

    Livewire::test('pages::catalogs.appointment-types')
        ->call('editAppointmentType', $appointmentType->id)
        ->set('form.dailyLimit', '1000')
        ->call('saveAppointmentType')
        ->assertHasErrors('form.dailyLimit')
        ->call('closeAppointmentType')
        ->assertSet('form.editingId', null)
        ->assertSet('form.name', '')
        ->assertSet('form.dailyLimit', '')
        ->assertHasNoErrors();
});

test('closing an untouched appointment type flyout skips the re-render', function () {
    actingAsTeamMember(TeamRole::Admin);

    $component = Livewire::test('pages::catalogs.appointment-types')->call('closeAppointmentType');

    expect($component->effects)->not->toHaveKey('html');

    $component->set('form.name', 'Passe')->call('closeAppointmentType');

    expect($component->effects)->toHaveKey('html');
});

test('daily limit errors name the field by its translated attribute', function () {
    actingAsTeamMember(TeamRole::Admin);

    $component = Livewire::test('pages::catalogs.appointment-types')
        ->set('form.name', 'Passe')
        ->set('form.dailyLimit', '1000')
        ->call('saveAppointmentType');

    expect($component->errors()->first('form.dailyLimit'))->toContain('limite diário de agendamentos');
});

test('the browser cannot choose which appointment type the form edits', function () {
    actingAsTeamMember(TeamRole::Admin);

    Livewire::test('pages::catalogs.appointment-types')
        ->set('form.editingId', 1);
})->throws(CannotUpdateLockedPropertyException::class);
