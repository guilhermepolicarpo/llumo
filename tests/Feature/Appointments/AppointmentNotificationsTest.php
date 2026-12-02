<?php

use App\Actions\Appointments\CreateAppointment;
use App\Enums\AppointmentMode;
use App\Enums\AppointmentStatus;
use App\Enums\TeamRole;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\AssistedPerson;
use App\Models\Mentor;
use App\Notifications\Appointments\AppointmentCanceledNotification;
use App\Notifications\Appointments\AppointmentRescheduledNotification;
use App\Notifications\Appointments\AppointmentScheduledNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    $this->travelTo('2026-12-01 10:00:00');
    Notification::fake();

    [$this->user, $this->team] = actingAsTeamMember(TeamRole::Owner);
    $this->team->update([
        'phone' => '11987654321',
        'street' => 'Rua das Flores',
        'number' => '120',
        'district' => 'Centro',
        'city' => 'Campinas',
        'state' => 'SP',
    ]);
});

/**
 * Schedule an appointment through the new appointment page.
 */
function scheduleThroughPage(AssistedPerson $assistedPerson, AppointmentType $appointmentType, string $date, string $mode = 'in_person'): void
{
    Livewire::test('pages::appointments.create')
        ->set('appointmentTypeId', (string) $appointmentType->id)
        ->set('mode', $mode)
        ->set('reason', 'Insônia')
        ->call('selectAssistedPerson', $assistedPerson->id)
        ->set('scheduledOn', $date)
        ->set('notes', 'Trazer exames')
        ->call('createAppointment')
        ->assertHasNoErrors();
}

test('scheduling an appointment emails the assisted person its date, arrival time, and the center address', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $type = AppointmentType::factory()->for($this->team)->startingAt([Weekday::Friday->value => '18:30'])->create();

    scheduleThroughPage($person, $type, '2026-12-04');

    Notification::assertSentTo($person, AppointmentScheduledNotification::class, function (AppointmentScheduledNotification $notification) use ($person, $type) {
        $mail = (string) $notification->toMail($person)->render();

        return str_contains($mail, $type->name)
            && str_contains($mail, '18:30')
            && str_contains($mail, 'Rua das Flores, 120')
            && ! str_contains($mail, 'Trazer exames');
    });
});

test('a remote appointment email tells the assisted person not to come to the center', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $type = AppointmentType::factory()->for($this->team)->create();

    scheduleThroughPage($person, $type, '2026-12-04', AppointmentMode::Remote->value);

    Notification::assertSentTo($person, AppointmentScheduledNotification::class, function (AppointmentScheduledNotification $notification) use ($person) {
        $mail = (string) $notification->toMail($person)->render();

        return str_contains($mail, e(__('This is a remote appointment: you do not need to come to the center.')))
            && ! str_contains($mail, 'Rua das Flores, 120');
    });
});

test('the email links to unsubscribing and carries the one-click unsubscribe headers', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->create(['scheduled_on' => '2026-12-04']);

    $message = (new AppointmentScheduledNotification($appointment))->toMail($person);
    $email = new Email;
    foreach ($message->callbacks as $callback) {
        $callback($email);
    }

    expect((string) $message->render())->toContain(e($person->notificationsUnsubscribeUrl()))
        ->and($email->getHeaders()->get('List-Unsubscribe')->getBodyAsString())->toBe('<'.$person->notificationsUnsubscribeUrl().'>')
        ->and($email->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString())->toBe('List-Unsubscribe=One-Click');
});

test('no email is sent to someone who unsubscribed or has no email', function (string $state) {
    $factory = AssistedPerson::factory()->for($this->team);
    $person = $state === 'unsubscribed' ? $factory->withEmail()->withoutNotifications()->create() : $factory->create();

    scheduleThroughPage($person, AppointmentType::factory()->for($this->team)->create(), '2026-12-04');

    Notification::assertNothingSent();
})->with(['unsubscribed', 'without email']);

test('canceling an appointment whose date has passed sends nothing', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->remote()->create(['scheduled_on' => '2026-11-27']);

    Livewire::test('pages::appointments.index')->call('perform', $appointment->id, 'cancel');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Canceled);
    Notification::assertNothingSent();
});

test('moving an appointment to another day emails the previous and new dates, while changing its notes does not', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->inPerson()->create(['scheduled_on' => '2026-12-04']);

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->set('notes', 'Nova observação')
        ->call('updateAppointment')
        ->assertHasNoErrors();

    Notification::assertNothingSent();

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment->fresh()])
        ->set('scheduledOn', '2026-12-11')
        ->call('updateAppointment')
        ->assertHasNoErrors();

    Notification::assertSentTo($person, AppointmentRescheduledNotification::class, function (AppointmentRescheduledNotification $notification) use ($person) {
        $mail = (string) $notification->toMail($person)->render();

        return $notification->previousScheduledOn->toDateString() === '2026-12-04'
            && str_contains($mail, today()->setDate(2026, 12, 4)->isoFormat('dddd, LL'))
            && str_contains($mail, today()->setDate(2026, 12, 11)->isoFormat('dddd, LL'));
    });
});

test('handing an appointment to another person cancels it for the first and schedules it for the second', function () {
    $previous = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $next = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($previous)->create(['scheduled_on' => '2026-12-04']);

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->call('selectAssistedPerson', $next->id)
        ->call('updateAppointment')
        ->assertHasNoErrors();

    Notification::assertSentTo($previous, AppointmentCanceledNotification::class);
    Notification::assertSentTo($next, AppointmentScheduledNotification::class);
    Notification::assertNotSentTo($previous, AppointmentScheduledNotification::class);
});

test('canceling an appointment emails the assisted person', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->create(['scheduled_on' => '2026-12-04']);

    Livewire::test('pages::appointments.index')->call('perform', $appointment->id, 'cancel');

    Notification::assertSentTo($person, AppointmentCanceledNotification::class);
});

test('an appointment scheduled in a transaction that rolls back sends nothing', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $type = AppointmentType::factory()->for($this->team)->create();

    try {
        DB::transaction(function () use ($person, $type) {
            app(CreateAppointment::class)->handle($this->team, $this->user, [
                'appointment_type_id' => $type->id,
                'assisted_person_id' => $person->id,
                'mode' => AppointmentMode::InPerson->value,
                'scheduled_on' => '2026-12-04',
            ]);

            throw new RuntimeException('Rolled back');
        });
    } catch (RuntimeException) {
    }

    Notification::assertNothingSent();
});

test('a return scheduled from the record emails the assisted person', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($this->team)->withRecord(),
        'scheduled_on' => '2026-12-01',
        'attendant_id' => $this->user,
    ]);

    Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) Mentor::factory()->for($this->team)->create()->id)
        ->set('form.returnAt', '2026-12-15')
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertSentTo($person, AppointmentScheduledNotification::class, fn (AppointmentScheduledNotification $notification) => $notification->appointment->scheduled_on->toDateString() === '2026-12-15');
});

test('removing a return from the record emails its cancellation', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->inProgress()->create([
        'appointment_type_id' => AppointmentType::factory()->for($this->team)->withRecord(),
        'scheduled_on' => '2026-12-01',
        'attendant_id' => $this->user,
    ]);
    $component = Livewire::test('pages::appointments.attend', ['appointment' => $appointment])
        ->set('form.mentorId', (string) Mentor::factory()->for($this->team)->create()->id)
        ->set('form.returnAt', '2026-12-15')
        ->call('save');

    $component->set('form.returnAt', '')->call('save')->assertHasNoErrors();

    Notification::assertSentTo($person, AppointmentCanceledNotification::class);
});

test('deleting a scheduled appointment emails its cancellation', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->create(['scheduled_on' => '2026-12-04']);

    Livewire::test('appointments.delete-appointment-modal')
        ->call('confirmDeleteAppointment', $appointment->id, $appointment->description)
        ->call('deleteAppointment')
        ->assertDispatched('appointment-deleted');

    Notification::assertSentTo($person, AppointmentCanceledNotification::class);
});

test('a deleted assisted person is not emailed', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->trashed()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->create(['scheduled_on' => '2026-12-04']);

    Livewire::test('pages::appointments.index')->call('perform', $appointment->id, 'cancel');

    Notification::assertNothingSent();
});

test('reopening a canceled appointment emails that it is scheduled again', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->canceled()->create(['scheduled_on' => '2026-12-04']);

    Livewire::test('pages::appointments.index')->call('perform', $appointment->id, 'reopen');

    Notification::assertSentTo($person, AppointmentScheduledNotification::class);
});

test('the person an appointment is taken from is told the date they were booked for', function () {
    $previous = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $next = AssistedPerson::factory()->for($this->team)->create();
    $appointment = Appointment::factory()->for($this->team)->for($previous)->create(['scheduled_on' => '2026-12-04']);

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->call('selectAssistedPerson', $next->id)
        ->set('scheduledOn', '2026-12-11')
        ->call('updateAppointment')
        ->assertHasNoErrors();

    Notification::assertSentTo($previous, AppointmentCanceledNotification::class, fn (AppointmentCanceledNotification $notification) => str_contains(
        (string) $notification->toMail($previous)->render(),
        today()->setDate(2026, 12, 4)->isoFormat('dddd, LL'),
    ));
});

test('reopening a no-show sends nothing, since the person was never told it changed', function () {
    $person = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($person)->inPerson()->noShow()->create(['scheduled_on' => '2026-12-01']);

    Livewire::test('pages::appointments.index')->call('perform', $appointment->id, 'reopen');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    Notification::assertNothingSent();
});

test('the person a past appointment is taken from is not told, even when it moves to a future date as it is handed over', function () {
    $previous = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $next = AssistedPerson::factory()->for($this->team)->withEmail()->create();
    $appointment = Appointment::factory()->for($this->team)->for($previous)->create(['scheduled_on' => '2026-11-27']);

    Livewire::test('pages::appointments.edit', ['appointment' => $appointment])
        ->call('selectAssistedPerson', $next->id)
        ->set('scheduledOn', '2026-12-04')
        ->call('updateAppointment')
        ->assertHasNoErrors();

    Notification::assertNotSentTo($previous, AppointmentCanceledNotification::class);
    Notification::assertSentTo($next, AppointmentScheduledNotification::class);
});
