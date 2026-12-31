<?php

use App\Enums\AppointmentMode;
use App\Enums\AttendanceSheetSection;
use App\Enums\InfiltrationRemovalPlace;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\AppointmentRecord;
use App\Models\AppointmentType;
use App\Models\AssistedPerson;
use App\Models\FluidicRemedy;
use App\Models\Guidance;
use App\Models\Mentor;
use App\Models\PassPrescription;
use App\Models\PassType;
use App\Models\User;
use Database\Factories\AppointmentFactory;
use Livewire\Livewire;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

beforeEach(function () {
    Pdf::fake();
});

test('members print the attendance sheet of a waiting appointment filled with the assisted person and the team catalogs', function () {
    $user = User::factory()->create();
    $team = teamOwnedBy($user, ['name' => 'Missionários', 'legal_name' => 'Casa Espírita Missionários da Luz', 'phone' => '34997292235']);
    Guidance::factory()->for($team)->create(['name' => 'Culto no lar']);
    PassType::factory()->for($team)->create(['name' => 'Passe com 3 médiuns']);
    $appointment = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Heloisa Garcia da Silva']),
    ]);

    $this->actingAs($user)
        ->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        expect($pdf->isInline())->toBeTrue()
            ->and($pdf->format)->toBe('a4')
            ->and($pdf->downloadName)->toBe('ficha-de-atendimento-heloisa-garcia-da-silva.pdf')
            ->and($pdf->getHtml())->toContain(
                'Heloisa Garcia da Silva',
                'Casa Espírita Missionários da Luz',
                '(34) 99729-2235',
                'Culto no lar',
                'Passe com 3 médiuns',
            )->and(substr_count($pdf->getHtml(), '<span class="blank digits"></span>:<span class="blank digits"></span>'))->toBe(2);

        return true;
    });
});

test('the attendance sheet is printable only once the assisted person arrived for an appointment that uses a record', function (Closure $state, bool $usesRecord, bool $printable) {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $appointmentType = AppointmentType::factory()->for($team);
    $appointment = $state(Appointment::factory()->for($team))->create([
        'appointment_type_id' => $usesRecord ? $appointmentType->withRecord() : $appointmentType,
    ]);

    $response = $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    $printable ? $response->assertOk() : $response->assertForbidden();
})->with([
    'waiting' => [fn (AppointmentFactory $factory) => $factory->waiting(), true, true],
    'in progress' => [fn (AppointmentFactory $factory) => $factory->inPerson()->inProgress(), true, true],
    'scheduled' => [fn (AppointmentFactory $factory) => $factory->inPerson(), true, false],
    'completed without a record' => [fn (AppointmentFactory $factory) => $factory->inPerson()->completed(), true, false],
    'completed with a record' => [fn (AppointmentFactory $factory) => $factory->inPerson()->completed()->has(AppointmentRecord::factory(), 'record'), true, true],
    'waiting without a record' => [fn (AppointmentFactory $factory) => $factory->waiting(), false, false],
]);

test('the attendance sheet of a completed appointment is printed filled in with its record', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    Guidance::factory()->for($team)->create(['name' => 'Culto no lar']);
    PassType::factory()->for($team)->create(['name' => 'Passe com 3 médiuns']);
    $appointment = Appointment::factory()->for($team)->inPerson()->completed()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $record = AppointmentRecord::factory()->for($appointment)->create([
        'mentor_id' => Mentor::factory()->for($team)->create(['name' => 'Irmã Clara']),
        'fluid_instructions' => 'Tomar em jejum',
        'infiltration_site' => 'Braço direito',
        'infiltration_remove_at' => '2026-10-21 18:30',
        'return_at' => '2026-10-24',
        'observations' => 'Manter o tratamento com regularidade',
    ]);
    $record->fluidicRemedies()->attach(FluidicRemedy::factory()->for($team)->create(['name' => 'Serotonina']), ['position' => 0]);
    $record->guidances()->attach(Guidance::factory()->for($team)->create(['name' => 'Tratamento do copo']), ['detail' => 'Por 21 dias']);
    PassPrescription::factory()->for($record, 'appointmentRecord')->create([
        'pass_type_id' => PassType::factory()->for($team)->create(['name' => 'Hidroterapia']),
        'quantity' => 7,
        'mode' => AppointmentMode::InPerson,
    ]);

    $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        expect($pdf->getHtml())->toContain(
            'Tratamento do copo',
            'Por 21 dias',
            'Hidroterapia',
            '21/10/2026 (quarta-feira)',
            'às',
            '18:30',
            '24/10/2026',
            'Manter o tratamento com regularidade',
            'Serotonina',
            'Tomar em jejum',
            'Irmã Clara',
        )->not->toContain('Culto no lar', 'Passe com 3 médiuns')
            ->and(substr_count($pdf->getHtml(), '<span class="blank digits"></span>:<span class="blank digits"></span>'))->toBe(1);

        return true;
    });
});

test('the attendance sheet of a direct infiltration has no removal day to fill in', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $appointment = Appointment::factory()->for($team)->inPerson()->completed()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    AppointmentRecord::factory()->for($appointment)->create([
        'infiltration_site' => 'Braço direito',
        'infiltration_removal_place' => InfiltrationRemovalPlace::Direct,
    ]);

    $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        expect($pdf->getHtml())
            ->toContain('Braço direito', 'Infiltração direta')
            ->not->toContain(__('Remove on day'));

        return true;
    });
});

test('the fluidic remedies of a filled sheet split into two columns when they would not fit one', function (int $remedyCount, bool $twoColumns) {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $appointment = Appointment::factory()->for($team)->inPerson()->completed()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $record = AppointmentRecord::factory()->for($appointment)->create(['fluid_instructions' => null]);
    FluidicRemedy::factory()->for($team)->count($remedyCount)->create()
        ->each(fn (FluidicRemedy $remedy, int $position) => $record->fluidicRemedies()->attach($remedy, ['position' => $position]));

    $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => str_contains($pdf->getHtml(), 'class="back-columns"') === $twoColumns);
})->with([
    'fitting one column' => [20, false],
    'overflowing one column' => [21, true],
]);

test('the guidances of a sheet split half and half into two columns when there are more than two', function (int $guidanceCount, array $columnSizes) {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    foreach (range(1, $guidanceCount) as $position) {
        Guidance::factory()->for($team)->create(['name' => sprintf('Orientação %02d', $position)]);
    }
    $appointment = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) use ($columnSizes) {
        preg_match_all('/class="guidance-column">(.*?)<\/td>/s', $pdf->getHtml(), $columns);

        expect(array_map(fn (string $column) => substr_count($column, 'class="item"'), $columns[1]))->toBe($columnSizes);

        return true;
    });
})->with([
    'two in one column' => [2, [2]],
    'three leave the bigger half on the left' => [3, [2, 1]],
    'four split in two' => [4, [2, 2]],
    'five leave the bigger half on the left' => [5, [3, 2]],
    'six split in two' => [6, [3, 3]],
]);

test('a filled sheet lists only the given guidances, ticked with their detail, splitting them in two columns', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $guidances = collect(['Alfa', 'Beta', 'Gama', 'Delta'])->map(fn (string $name) => Guidance::factory()->for($team)->create(['name' => $name]));
    $appointment = Appointment::factory()->for($team)->inPerson()->completed()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $record = AppointmentRecord::factory()->for($appointment)->create();
    $record->guidances()->attach($guidances->firstWhere('name', 'Beta'));
    $record->guidances()->attach($guidances->firstWhere('name', 'Gama'), ['detail' => 'Por 21 dias']);
    $record->guidances()->attach($guidances->firstWhere('name', 'Delta'));

    $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        preg_match_all('/class="guidance-column">(.*?)<\/td>/s', $pdf->getHtml(), $columns);

        expect(array_map(fn (string $column) => substr_count($column, 'class="tick"'), $columns[1]))->toBe([2, 1])
            ->and($pdf->getHtml())->toContain('Por 21 dias')->not->toContain('Alfa');

        return true;
    });
});

test('a blank sheet prints only the sections, guidances and passes the team chose', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $team->update(['attendance_sheet_hidden_sections' => [AttendanceSheetSection::Infiltration, AttendanceSheetSection::Observations, AttendanceSheetSection::FluidicRemedies]]);
    Guidance::factory()->for($team)->create(['name' => 'Culto no lar']);
    Guidance::factory()->for($team)->leftOffAttendanceSheet()->create(['name' => 'Tratamento do copo']);
    PassType::factory()->for($team)->create(['name' => 'Passe com 3 médiuns']);
    PassType::factory()->for($team)->leftOffAttendanceSheet()->create(['name' => 'Hidroterapia']);
    $appointment = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        expect($pdf->getHtml())
            ->toContain('Culto no lar', 'Passe com 3 médiuns', 'Retorno')
            ->not->toContain('Tratamento do copo', 'Hidroterapia', 'Infiltração', 'Observações', 'Fluídicos', 'class="notes-line"');

        return true;
    });
});

test('a blank sheet leaves out the guidances and passes sections the team hid', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $team->update(['attendance_sheet_hidden_sections' => [AttendanceSheetSection::Guidances, AttendanceSheetSection::Passes]]);
    Guidance::factory()->for($team)->create(['name' => 'Culto no lar']);
    PassType::factory()->for($team)->create(['name' => 'Passe com 3 médiuns']);
    $appointment = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        expect($pdf->getHtml())
            ->toContain('Infiltração', 'Fluídicos')
            ->not->toContain('Culto no lar', 'Passe com 3 médiuns', 'Orientações');

        return true;
    });
});

test('a filled sheet shows everything recorded, whatever the team hides from the blank sheet', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $team->update(['attendance_sheet_hidden_sections' => AttendanceSheetSection::cases()]);
    $appointment = Appointment::factory()->for($team)->inPerson()->completed()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $record = AppointmentRecord::factory()->for($appointment)->create([
        'infiltration_site' => 'Braço direito',
        'observations' => 'Manter o tratamento com regularidade',
    ]);
    $record->fluidicRemedies()->attach(FluidicRemedy::factory()->for($team)->create(['name' => 'Serotonina']), ['position' => 0]);
    $record->guidances()->attach(Guidance::factory()->for($team)->leftOffAttendanceSheet()->create(['name' => 'Tratamento do copo']));
    PassPrescription::factory()->for($record, 'appointmentRecord')->create([
        'pass_type_id' => PassType::factory()->for($team)->leftOffAttendanceSheet()->create(['name' => 'Hidroterapia']),
    ]);

    $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        expect($pdf->getHtml())->toContain(
            'Tratamento do copo',
            'Hidroterapia',
            'Braço direito',
            'Retorno',
            'Manter o tratamento com regularidade',
            'Serotonina',
        );

        return true;
    });
});

test('the attendance sheet of another team appointment is not found', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $otherTeam = teamOwnedBy(User::factory()->create());
    $appointment = Appointment::factory()->for($otherTeam)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($otherTeam)->withRecord(),
    ]);

    $this->get(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $appointment]))
        ->assertNotFound();
});

test('the batch prints the sheets of the day waiting appointments that use a record, in arrival order', function () {
    $this->travelTo('2026-09-23 19:30:00');
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $recordType = AppointmentType::factory()->for($team)->withRecord()->create();
    $arrivedLater = Appointment::factory()->for($team)->for($recordType)->waiting()->create(['received_at' => '2026-09-23 19:20:00']);
    $arrivedFirst = Appointment::factory()->for($team)->for($recordType)->waiting()->create(['received_at' => '2026-09-23 19:00:00']);
    Appointment::factory()->for($team)->for($recordType)->inPerson()->create(['scheduled_on' => '2026-09-23']);
    Appointment::factory()->for($team)->for($recordType)->inPerson()->inProgress()->create();
    Appointment::factory()->for($team)->waiting()->create();
    Appointment::factory()->for($team)->for($recordType)->waiting()->create(['scheduled_on' => '2026-09-22']);
    $otherTeam = teamOwnedBy(User::factory()->create());
    Appointment::factory()->for($otherTeam)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($otherTeam)->withRecord(),
    ]);

    $this->get(route('appointments.attendance-sheets', ['current_team' => $team]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) use ($arrivedFirst, $arrivedLater) {
        expect($pdf->viewData['appointments']->modelKeys())->toBe([$arrivedFirst->id, $arrivedLater->id])
            ->and($pdf->downloadName)->toBe('fichas-de-atendimento-2026-09-23.pdf');

        return true;
    });
});

test('the batch prints the waiting appointments of the given day', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $appointment = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'scheduled_on' => '2026-09-22',
    ]);

    $this->get(route('appointments.attendance-sheets', ['current_team' => $team, 'date' => '2026-09-22']));

    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->viewData['appointments']->modelKeys() === [$appointment->id]);
});

test('the batch prints only the selected sheets that can be printed, in arrival order', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $recordType = AppointmentType::factory()->for($team)->withRecord()->create();
    $arrivedLater = Appointment::factory()->for($team)->for($recordType)->waiting()->create(['received_at' => now()]);
    $arrivedFirst = Appointment::factory()->for($team)->for($recordType)->waiting()->create(['received_at' => now()->subHour()]);
    Appointment::factory()->for($team)->for($recordType)->waiting()->create();
    $inProgress = Appointment::factory()->for($team)->for($recordType)->inPerson()->inProgress()->create();
    $otherTeam = teamOwnedBy(User::factory()->create());
    $otherTeamAppointment = Appointment::factory()->for($otherTeam)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($otherTeam)->withRecord(),
    ]);

    $this->get(route('appointments.attendance-sheets', [
        'current_team' => $team,
        'ids' => [$arrivedLater->id, $arrivedFirst->id, $inProgress->id, $otherTeamAppointment->id],
    ]));

    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->viewData['appointments']->modelKeys() === [$arrivedFirst->id, $arrivedLater->id]);
});

test('the batch rejects malformed selected sheets', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $this->get(route('appointments.attendance-sheets', ['current_team' => $team, 'ids' => ['abc']]))
        ->assertSessionHasErrors('ids.0');
});

test('the batch is not found when nobody is waiting', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    Appointment::factory()->for($team)->inPerson()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'scheduled_on' => today(),
    ]);

    $this->get(route('appointments.attendance-sheets', ['current_team' => $team]))
        ->assertNotFound();
});

test('the batch rejects a malformed date', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $this->get(route('appointments.attendance-sheets', ['current_team' => $team, 'date' => '22/09/2026']))
        ->assertSessionHasErrors('date');
});

test('the batch of a team the user does not belong to is forbidden', function () {
    actingAsTeamMember(TeamRole::Owner);
    $otherTeam = teamOwnedBy(User::factory()->create());

    $this->get(route('appointments.attendance-sheets', ['current_team' => $otherTeam]))
        ->assertForbidden();
});

test('the list prints every in-person appointment of the day, whatever its type and status, grouped by type and sorted by name', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $removal = AppointmentType::factory()->for($team)->create(['name' => 'Retirada de Infiltração']);
    $healing = AppointmentType::factory()->for($team)->withRecord()->create(['name' => 'Tratamento de Cura']);
    $person = fn (string $name) => ['assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => $name])];
    $inPerson = Appointment::factory()->for($team)->inPerson();
    $scheduled = $inPerson->for($removal)->create(['scheduled_on' => today(), ...$person('Vera Lúcia')]);
    $canceled = $inPerson->for($removal)->canceled()->create(['scheduled_on' => today(), ...$person('Bruno Alves')]);
    $missed = $inPerson->for($removal)->noShow()->create(['scheduled_on' => today(), ...$person('Elisa Rocha')]);
    $waiting = $inPerson->for($healing)->waiting()->create($person('Ana Paula'));
    $inProgress = $inPerson->for($healing)->inProgress()->create($person('Carlos Mendes'));
    $completed = $inPerson->for($healing)->completed()->create(['scheduled_on' => today(), ...$person('Denise Prado')]);
    Appointment::factory()->for($team)->for($removal)->remote()->create(['scheduled_on' => today()]);
    Appointment::factory()->for($team)->for($healing)->remote()->inProgress()->create(['scheduled_on' => today()]);
    $inPerson->for($removal)->create(['scheduled_on' => today()->addDay()]);
    Appointment::factory()->for(teamOwnedBy(User::factory()->create()))->inPerson()->create(['scheduled_on' => today()]);

    $this->get(route('appointments.attendance-sheets', ['current_team' => $team, 'print' => 'list']));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) use ($scheduled, $canceled, $missed, $waiting, $inProgress, $completed) {
        $listGroups = $pdf->viewData['listGroups']->map(fn ($group) => $group->pluck('id')->all())->all();

        expect($listGroups)->toBe([
            'Retirada de Infiltração' => [$canceled->id, $missed->id, $scheduled->id],
            'Tratamento de Cura' => [$waiting->id, $inProgress->id, $completed->id],
        ])->and($pdf->viewData['appointments'])->toBeEmpty()
            ->and($pdf->downloadName)->toBe('lista-de-agendamentos-'.today()->format('Y-m-d').'.pdf');

        return true;
    });
});

test('the list prints only the selected in-person appointments, grouped by type', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $removal = AppointmentType::factory()->for($team)->create(['name' => 'Retirada de Infiltração']);
    $healing = AppointmentType::factory()->for($team)->withRecord()->create(['name' => 'Tratamento de Cura']);
    $selectedRemoval = Appointment::factory()->for($team)->for($removal)->inPerson()->create(['scheduled_on' => today()]);
    $selectedHealing = Appointment::factory()->for($team)->for($healing)->waiting()->create();
    Appointment::factory()->for($team)->for($removal)->inPerson()->create(['scheduled_on' => today()]);
    $selectedRemote = Appointment::factory()->for($team)->for($removal)->remote()->create(['scheduled_on' => today()]);

    $this->get(route('appointments.attendance-sheets', [
        'current_team' => $team,
        'print' => 'list',
        'ids' => [$selectedRemoval->id, $selectedHealing->id, $selectedRemote->id],
    ]));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) use ($selectedRemoval, $selectedHealing) {
        expect($pdf->viewData['listGroups']->map(fn ($group) => $group->pluck('id')->all())->all())->toBe([
            'Retirada de Infiltração' => [$selectedRemoval->id],
            'Tratamento de Cura' => [$selectedHealing->id],
        ]);

        return true;
    });
});

test('the sheets and the list print together, the list showing each name with the age and address below', function () {
    $this->travelTo('2026-11-20 19:00:00');
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $sheet = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    Appointment::factory()->for($team)->inPerson()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->create(['name' => 'Retirada de Infiltração']),
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create([
            'name' => 'Vera Lúcia Souza',
            'birth_date' => '1980-05-10',
            'city' => 'Uberlândia',
            'state' => 'MG',
        ]),
        'scheduled_on' => '2026-11-20',
    ]);

    $this->get(route('appointments.attendance-sheets', ['current_team' => $team, 'print' => 'both']));

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) use ($sheet) {
        expect($pdf->viewData['appointments']->modelKeys())->toBe([$sheet->id])
            ->and($pdf->viewData['listGroups']->flatten()->pluck('id'))->toContain($sheet->id)
            ->and($pdf->downloadName)->toBe('fichas-e-lista-2026-11-20.pdf')
            ->and($pdf->getHtml())->toContain('Lista de agendamentos', 'Retirada de Infiltração · 1', 'Vera Lúcia Souza', '46 anos', 'Uberlândia - MG');

        return true;
    });
});

test('the batch rejects an unknown print option', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);

    $this->get(route('appointments.attendance-sheets', ['current_team' => $team, 'print' => 'everything']))
        ->assertSessionHasErrors('print');
});

test('the appointments list offers to print the sheet of waiting appointments only', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $recordType = AppointmentType::factory()->for($team)->withRecord()->create();
    $scheduled = Appointment::factory()->for($team)->for($recordType)->inPerson()->create(['scheduled_on' => today()]);

    Livewire::test('pages::appointments.index')
        ->assertDontSeeHtml('data-test="appointment-print-sheet-menu-item"')
        ->assertDontSee(route('appointments.attendance-sheets', ['current_team' => $team, 'date' => today()->toDateString(), 'print' => 'sheets']));

    $scheduled->update(['status' => 'waiting', 'received_at' => now()]);
    $alsoWaiting = Appointment::factory()->for($team)->for($recordType)->waiting()->create();

    $component = Livewire::test('pages::appointments.index')
        ->assertSeeHtml('data-test="appointment-print-sheet-menu-item"')
        ->assertSeeHtml(route('appointments.attendance-sheet', ['current_team' => $team, 'appointment' => $scheduled]))
        ->assertSee(route('appointments.attendance-sheets', [
            'current_team' => $team,
            'date' => today()->toDateString(),
            'print' => 'sheets',
            'ids' => [$scheduled->id, $alsoWaiting->id],
        ]));

    expect($component->html())->toMatch('/data-test="appointments-print-count">\s*2\s*</');
});

test('the appointments list lets only the waiting sheets and the in-person appointments be picked to print', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $recordType = AppointmentType::factory()->for($team)->withRecord()->create();
    $waiting = Appointment::factory()->for($team)->for($recordType)->waiting()->create();
    $canceled = Appointment::factory()->for($team)->for($recordType)->inPerson()->canceled()->create(['scheduled_on' => today()]);
    $remote = Appointment::factory()->for($team)->for($recordType)->remote()->create(['scheduled_on' => today()]);

    $component = Livewire::test('pages::appointments.index')
        ->assertSeeHtml('data-test="appointments-select-all-to-print"')
        ->set('selectedPrintIds', [(string) $waiting->id, (string) $canceled->id, (string) $remote->id])
        ->assertSet('selectedPrintIds', [(string) $waiting->id, (string) $canceled->id]);

    expect(substr_count($component->html(), 'data-test="appointment-select-to-print"'))->toBe(2);
});

test('picking the sheets to print keeps the current page of the appointments list', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $recordType = AppointmentType::factory()->for($team)->withRecord()->create();
    $waiting = Appointment::factory()->count(6)->for($team)->for($recordType)->waiting()->create();

    Livewire::test('pages::appointments.index')
        ->call('nextPage')
        ->set('selectedPrintIds', [(string) $waiting->first()->id])
        ->assertSet('paginators.page', 2)
        ->assertSet('selectedPrintIds', [(string) $waiting->first()->id]);
});

test('changing the listed day forgets the sheets picked to print', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $recordType = AppointmentType::factory()->for($team)->withRecord()->create();
    $waiting = Appointment::factory()->for($team)->for($recordType)->waiting()->create();

    Livewire::test('pages::appointments.index')
        ->set('selectedPrintIds', [(string) $waiting->id])
        ->set('date', today()->addDay()->toDateString())
        ->assertSet('selectedPrintIds', []);
});

test('leaving the listed day with sheets picked to print stops offering to print', function (Closure $leaveDay) {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $waiting = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);

    $component = Livewire::test('pages::appointments.index')->set('selectedPrintIds', [(string) $waiting->id]);

    $leaveDay($component)
        ->assertSet('selectedPrintIds', [])
        ->assertDontSeeHtml('data-test="appointments-print-button"');
})->with([
    'pending list' => [fn ($component) => $component->call('showPending')],
    'every date' => [fn ($component) => $component->set('date', '')],
    'empty day' => [fn ($component) => $component->set('date', today()->addDay()->toDateString())],
]);

test('searching for another person keeps the appointments already picked to print', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $recordType = AppointmentType::factory()->for($team)->withRecord()->create();
    [$ana, $bruno] = collect(['Ana Souza', 'Bruno Lima'])->map(fn (string $name) => Appointment::factory()->for($team)->for($recordType)->waiting()->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => $name]),
    ]));

    Livewire::test('pages::appointments.index')
        ->set('search', 'Ana')
        ->set('selectedPrintIds', [(string) $ana->id])
        ->set('search', 'Bruno')
        ->assertSet('selectedPrintIds', [(string) $ana->id])
        ->set('selectedPrintIds', [(string) $ana->id, (string) $bruno->id])
        ->set('search', 'Nobody by this name')
        ->assertSee(route('appointments.attendance-sheets', [
            'current_team' => $team,
            'date' => today()->toDateString(),
            'print' => 'sheets',
            'ids' => [$ana->id, $bruno->id],
        ]))
        ->set('search', '')
        ->assertSet('selectedPrintIds', [(string) $ana->id, (string) $bruno->id]);
});

test('searching for someone without a sheet keeps offering the sheets already picked to print', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $sheet = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Ana Souza']),
    ]);
    Appointment::factory()->for($team)->inPerson()->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Bruno Lima']),
        'scheduled_on' => today(),
    ]);

    Livewire::test('pages::appointments.index')
        ->set('selectedPrintIds', [(string) $sheet->id])
        ->set('search', 'Bruno')
        ->assertSee(route('appointments.attendance-sheets', [
            'current_team' => $team,
            'date' => today()->toDateString(),
            'print' => 'sheets',
            'ids' => [$sheet->id],
        ]));
});

test('clearing the picked appointments offers to print only what the search lists again', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Ana Souza']),
    ]);
    $listed = Appointment::factory()->for($team)->inPerson()->create([
        'assisted_person_id' => AssistedPerson::factory()->for($team)->create(['name' => 'Bruno Lima']),
        'scheduled_on' => today(),
    ]);

    Livewire::test('pages::appointments.index')
        ->set('search', 'Bruno')
        ->set('selectedPrintIds', [(string) $listed->id])
        ->assertSeeHtml('data-test="appointments-print-menu"')
        ->call('clearPrintSelection')
        ->assertSet('selectedPrintIds', [])
        ->assertDontSeeHtml('data-test="appointments-print-menu"');
});

test('filtering the appointments forgets the ones picked to print that the filter leaves out', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    [$kept, $leftOut] = Appointment::factory()->count(2)->for($team)->inPerson()->create(['scheduled_on' => today()]);

    Livewire::test('pages::appointments.index')
        ->set('selectedPrintIds', [(string) $kept->id, (string) $leftOut->id])
        ->set('appointmentTypeIds', [(string) $kept->appointment_type_id])
        ->assertSet('selectedPrintIds', [(string) $kept->id]);
});

test('the appointments list offers to print the list and both from the print button dropdown', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    $sheet = Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $listed = Appointment::factory()->for($team)->inPerson()->create(['scheduled_on' => today()]);

    $component = Livewire::test('pages::appointments.index')
        ->assertSeeHtml('data-test="appointments-print-menu"')
        ->assertSee(route('appointments.attendance-sheets', [
            'current_team' => $team,
            'date' => today()->toDateString(),
            'print' => 'list',
            'ids' => [$listed->id],
        ]))
        ->set('selectedPrintIds', [(string) $listed->id])
        ->assertSet('selectedPrintIds', [(string) $listed->id]);

    expect(substr_count($component->html(), 'data-test="appointment-select-to-print"'))->toBe(2);
});

test('the appointment type filter narrows what the appointments list prints', function () {
    [, $team] = actingAsTeamMember(TeamRole::Owner);
    Appointment::factory()->for($team)->waiting()->create([
        'appointment_type_id' => AppointmentType::factory()->for($team)->withRecord(),
    ]);
    $removal = AppointmentType::factory()->for($team)->create(['name' => 'Retirada de Infiltração']);
    $listed = Appointment::factory()->for($team)->for($removal)->inPerson()->create(['scheduled_on' => today()]);

    $component = Livewire::test('pages::appointments.index')
        ->set('appointmentTypeIds', [(string) $removal->id])
        ->assertDontSeeHtml('data-test="appointments-print-menu"')
        ->assertSee(route('appointments.attendance-sheets', [
            'current_team' => $team,
            'date' => today()->toDateString(),
            'print' => 'list',
            'ids' => [$listed->id],
        ]));

    expect($component->html())->toMatch('/data-test="appointments-print-count">\s*1\s*</');
});
