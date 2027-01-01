<?php

use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\AppointmentTypeDate;
use Livewire\Livewire;

/**
 * Get the dates in the calendar of the type, as "Y-m-d".
 *
 * @return list<string>
 */
function calendarOf(AppointmentType $appointmentType): array
{
    return $appointmentType->dates()->orderBy('date')->get()
        ->map(fn (AppointmentTypeDate $date): string => $date->date->toDateString())
        ->all();
}

beforeEach(function () {
    $this->travelTo('2027-01-04 10:00:00');
});

test('admins set the dates of several types at once, sharing days and keeping what is not shown', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $hp = AppointmentType::factory()->for($team)->withRecord()->withCalendar('2026-12-16', '2027-01-06', '2027-01-15')->create(['name' => 'HP']);
    $rlp = AppointmentType::factory()->for($team)->withRecord()->withCalendar('2027-01-15')->create(['name' => 'RLP']);
    $withoutCalendar = AppointmentType::factory()->for($team)->withCalendar('2027-01-20')->create(['uses_calendar' => false]);

    Livewire::test('pages::catalogs.appointment-calendar')
        ->call('editDates')
        ->assertSet('dates', ['2027-01-06' => [(string) $hp->id], '2027-01-15' => [(string) $hp->id, (string) $rlp->id]])
        ->set('dates', ['2027-01-06' => [(string) $hp->id, (string) $rlp->id], '2027-01-27' => [(string) $rlp->id]])
        ->call('saveDates')
        ->assertHasNoErrors()
        ->assertSee('Janeiro de 2027');

    expect(calendarOf($hp))->toBe(['2026-12-16', '2027-01-06'])
        ->and(calendarOf($rlp))->toBe(['2027-01-06', '2027-01-27'])
        ->and(calendarOf($withoutCalendar))->toBe(['2027-01-20']);
});

test('saving keeps what someone else changed since the panel was opened', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $hp = AppointmentType::factory()->for($team)->withCalendar('2027-01-06', '2027-01-08')->create();
    $rlp = AppointmentType::factory()->for($team)->withCalendar('2027-01-13')->create();

    $component = Livewire::test('pages::catalogs.appointment-calendar')->call('editDates');

    $rlp->dates()->delete();
    $rlp->dates()->createMany([['date' => '2027-01-15'], ['date' => '2027-01-20']]);

    $component
        ->set('dates', ['2027-01-06' => [(string) $hp->id], '2027-01-13' => [(string) $rlp->id], '2027-01-20' => [(string) $hp->id, (string) $rlp->id]])
        ->call('saveDates')
        ->assertHasNoErrors();

    expect(calendarOf($hp))->toBe(['2027-01-06', '2027-01-20'])
        ->and(calendarOf($rlp))->toBe(['2027-01-15', '2027-01-20']);
});

test('a date that clashes with what someone else set since the panel was opened is rejected', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $intervention = AppointmentType::factory()->for($team)->withCalendar('2027-01-20')->exclusive()->create();
    $hp = AppointmentType::factory()->for($team)->withRecord()->withCalendar()->create();

    $component = Livewire::test('pages::catalogs.appointment-calendar')->call('editDates');

    $hp->dates()->create(['date' => '2027-01-06']);

    $component
        ->set('dates', ['2027-01-06' => [(string) $intervention->id]])
        ->call('saveDates')
        ->assertHasErrors('dates');

    expect(calendarOf($intervention))->toBe(['2027-01-20'])
        ->and(calendarOf($hp))->toBe(['2027-01-06']);
});

test('an exclusive type shares its day only with types without a record', function (bool $requiresRecord, bool $exclusiveRequiresRecord) {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $exclusive = AppointmentType::factory()->for($team)->withCalendar()->exclusive()->create(['requires_record' => $exclusiveRequiresRecord]);
    $other = AppointmentType::factory()->for($team)->withCalendar()->create(['requires_record' => $requiresRecord]);

    $component = Livewire::test('pages::catalogs.appointment-calendar')
        ->set('dates', ['2027-01-06' => [(string) $other->id, (string) $exclusive->id]])
        ->call('saveDates');

    $requiresRecord ? $component->assertHasErrors('dates') : $component->assertHasNoErrors();

    expect(calendarOf($exclusive))->toBe($requiresRecord ? [] : ['2027-01-06']);
})->with([
    'other type with a record' => [true, true],
    'other type with a record, exclusive one without' => [true, false],
    'other type without a record' => [false, true],
]);

test('past dates, malformed dates and types without a calendar or of another team are rejected', function (string $date, string $type) {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $types = [
        'calendar' => AppointmentType::factory()->for($team)->withCalendar()->create(),
        'no calendar' => AppointmentType::factory()->for($team)->create(),
        'another team' => AppointmentType::factory()->withCalendar()->create(),
    ];

    Livewire::test('pages::catalogs.appointment-calendar')
        ->set('dates', [$date => [(string) $types[$type]->id]])
        ->call('saveDates')
        ->assertHasErrors('dates');

    expect(AppointmentTypeDate::count())->toBe(0);
})->with([
    'past date' => ['2027-01-03', 'calendar'],
    'malformed date' => ['06/01/2027', 'calendar'],
    'type without a calendar' => ['2027-01-06', 'no calendar'],
    'type of another team' => ['2027-01-06', 'another team'],
]);

test('an exclusive day keeps the appointments already scheduled and tells how many of them have a record', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $intervention = AppointmentType::factory()->for($team)->withRecord()->withCalendar()->exclusive()->create();
    $healing = AppointmentType::factory()->for($team)->withRecord()->create();
    $onDay = fn () => Appointment::factory()->for($team)->state(['scheduled_on' => '2027-01-06']);
    $onDay()->count(2)->create(['appointment_type_id' => $healing]);
    $onDay()->canceled()->create(['appointment_type_id' => $healing]);
    $onDay()->create(['appointment_type_id' => $intervention]);
    $onDay()->create(['appointment_type_id' => AppointmentType::factory()->for($team)]);

    Livewire::test('pages::catalogs.appointment-calendar')
        ->set('dates', ['2027-01-06' => [(string) $intervention->id]])
        ->call('saveDates')
        ->assertHasNoErrors()
        ->assertSee('2 agendamentos com ficha em dia exclusivo');

    expect($team->appointments()->count())->toBe(5);
});

test('members who do not manage the center cannot open the calendar settings', function () {
    actingAsTeamMember(TeamRole::Member);

    Livewire::test('pages::catalogs.appointment-calendar')->assertForbidden();
});
