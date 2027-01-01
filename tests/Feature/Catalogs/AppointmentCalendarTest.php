<?php

use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\AppointmentTypeDate;
use App\Models\Team;
use Livewire\Livewire;

/**
 * Get the type name each of the team's reserved dates belongs to, keyed by "Y-m-d".
 *
 * @return array<string, string>
 */
function reservedDatesOf(Team $team): array
{
    return $team->appointmentTypeDates()->with('appointmentType')->orderBy('date')->get()
        ->mapWithKeys(fn (AppointmentTypeDate $reserved): array => [$reserved->date->toDateString() => $reserved->appointmentType->name])
        ->all();
}

beforeEach(function () {
    $this->travelTo('2027-01-04 10:00:00');
});

test('admins set the dates of several types at once, keeping the past ones', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $hp = AppointmentType::factory()->for($team)->create(['name' => 'HP']);
    $rlp = AppointmentType::factory()->for($team)->create(['name' => 'RLP']);
    AppointmentTypeDate::factory()->for($team)->for($hp)->createMany([['date' => '2026-12-16'], ['date' => '2027-01-06'], ['date' => '2027-01-15'], ['date' => '2027-01-20']]);

    Livewire::test('pages::catalogs.appointment-calendar')
        ->call('editDates')
        ->assertSet('dates', ['2027-01-06' => (string) $hp->id, '2027-01-15' => (string) $hp->id, '2027-01-20' => (string) $hp->id])
        ->set('dates', ['2027-01-06' => (string) $hp->id, '2027-01-15' => (string) $rlp->id, '2027-01-27' => (string) $rlp->id])
        ->call('saveDates')
        ->assertHasNoErrors()
        ->assertSee('Janeiro de 2027');

    expect(reservedDatesOf($team))->toBe([
        '2026-12-16' => 'HP',
        '2027-01-06' => 'HP',
        '2027-01-15' => 'RLP',
        '2027-01-27' => 'RLP',
    ]);
});

test('past dates, malformed dates and types of another team are rejected', function (string $date, bool $ownType) {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $type = $ownType ? AppointmentType::factory()->for($team)->create() : AppointmentType::factory()->create();

    Livewire::test('pages::catalogs.appointment-calendar')
        ->set('dates', [$date => (string) $type->id])
        ->call('saveDates')
        ->assertHasErrors('dates');

    expect(AppointmentTypeDate::count())->toBe(0);
})->with([
    'past date' => ['2027-01-03', true],
    'malformed date' => ['06/01/2027', true],
    'type of another team' => ['2027-01-06', false],
]);

test('two teams can reserve the same date', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $type = AppointmentType::factory()->for($team)->create(['name' => 'HP']);
    $otherTeamType = AppointmentType::factory()->create();
    AppointmentTypeDate::factory()->for($otherTeamType->team)->for($otherTeamType)->create(['date' => '2027-01-06']);

    Livewire::test('pages::catalogs.appointment-calendar')
        ->set('dates', ['2027-01-06' => (string) $type->id])
        ->call('saveDates')
        ->assertHasNoErrors();

    expect(reservedDatesOf($team))->toBe(['2027-01-06' => 'HP'])
        ->and(reservedDatesOf($otherTeamType->team))->toHaveKey('2027-01-06');
});

test('reserving a date keeps the appointments of other types and tells how many there are', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $hp = AppointmentType::factory()->for($team)->create();
    $other = AppointmentType::factory()->for($team)->create();
    $onDate = fn () => Appointment::factory()->for($team)->state(['scheduled_on' => '2027-01-06']);
    $onDate()->count(2)->create(['appointment_type_id' => $other]);
    $onDate()->canceled()->create(['appointment_type_id' => $other]);
    $onDate()->create(['appointment_type_id' => $hp]);

    Livewire::test('pages::catalogs.appointment-calendar')
        ->set('dates', ['2027-01-06' => (string) $hp->id])
        ->call('saveDates')
        ->assertHasNoErrors()
        ->assertSee('2 agendamentos de outros tipos');

    expect($team->appointments()->count())->toBe(4);
});

test('removing the calendar of a type releases all its dates and only its own', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $hp = AppointmentType::factory()->for($team)->create(['name' => 'HP']);
    $rlp = AppointmentType::factory()->for($team)->create(['name' => 'RLP']);
    AppointmentTypeDate::factory()->for($team)->for($hp)->createMany([['date' => '2026-12-16'], ['date' => '2027-01-06']]);
    AppointmentTypeDate::factory()->for($team)->for($rlp)->create(['date' => '2027-01-15']);

    Livewire::test('pages::catalogs.appointment-calendar')
        ->call('confirmRemoveCalendar', $hp->id)
        ->call('removeCalendar');

    expect(reservedDatesOf($team))->toBe(['2027-01-15' => 'RLP']);
});

test('deleting a type releases its dates', function () {
    [, $team] = actingAsTeamMember(TeamRole::Admin);
    $type = AppointmentType::factory()->for($team)->create();
    AppointmentTypeDate::factory()->for($team)->for($type)->create(['date' => '2027-01-06']);

    Livewire::test('pages::catalogs.appointment-types')
        ->call('confirmDeleteAppointmentType', $type->id)
        ->call('deleteAppointmentType');

    $this->assertSoftDeleted($type);
    expect($team->appointmentTypeDates()->count())->toBe(0);
});

test('members who do not manage the center cannot open the calendar settings', function () {
    actingAsTeamMember(TeamRole::Member);

    Livewire::test('pages::catalogs.appointment-calendar')->assertForbidden();
});
