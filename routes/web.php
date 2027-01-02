<?php

use App\Actions\Appointments\BuildAttendanceSheets;
use App\Actions\Appointments\BuildRemotePassSheet;
use App\Actions\AssistedPeople\UnsubscribeFromNotifications;
use App\Enums\AppointmentPrint;
use App\Http\Middleware\EnsureTeamMembership;
use App\Models\Appointment;
use App\Models\AssistedPerson;
use App\Models\Team;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

// The public site is served from the CDN so the server can scale to zero: it must stay out of the web group, since session cookies prevent caching.
Route::withoutMiddleware('web')
    ->middleware(SetCacheHeaders::using('public;max_age=300;s_maxage=604800;etag'))
    ->group(function () {
        Route::view('/', 'welcome')->name('home');

        Route::get('apoie', function (): View {
            abort_unless(config('llumo.support_page'), 404);

            return view('support');
        })->name('support');
    });

Route::livewire('onboarding', 'pages::onboarding.index')
    ->middleware(['auth', 'verified'])
    ->name('onboarding');

// Reached from the signed link in a notification, so it needs no login. The page only unsubscribes on a button press,
// while the POST is the one-click unsubscribe mail clients send (RFC 8058), which carries no CSRF token.
Route::livewire('notifications/unsubscribe/{assistedPerson}', 'pages::notifications.unsubscribe')
    ->middleware('signed')
    ->name('notifications.unsubscribe');

Route::post('notifications/unsubscribe/{assistedPerson}', function (AssistedPerson $assistedPerson, UnsubscribeFromNotifications $unsubscribeFromNotifications): Response {
    $unsubscribeFromNotifications->handle($assistedPerson);

    return response()->noContent(200);
})
    ->middleware('signed')
    ->withoutMiddleware(PreventRequestForgery::class);

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->scopeBindings()
    ->group(function () {
        Route::livewire('dashboard', 'pages::dashboard.index')->name('dashboard');

        Route::livewire('assisted-people', 'pages::assisted-people.index')->name('assisted-people.index');
        Route::livewire('assisted-people/create', 'pages::assisted-people.create')->name('assisted-people.create');
        Route::livewire('assisted-people/{assistedPerson}', 'pages::assisted-people.show')->name('assisted-people.show');
        Route::livewire('assisted-people/{assistedPerson}/edit', 'pages::assisted-people.edit')->name('assisted-people.edit');

        Route::livewire('appointments', 'pages::appointments.index')->name('appointments.index');
        Route::livewire('appointments/create', 'pages::appointments.create')->name('appointments.create');
        Route::livewire('appointments/{appointment}/edit', 'pages::appointments.edit')->name('appointments.edit');
        Route::livewire('appointments/{appointment}/attend', 'pages::appointments.attend')->name('appointments.attend');

        Route::get('appointments/attendance-sheets', function (Request $request, Team $current_team, BuildAttendanceSheets $buildAttendanceSheets) {
            Gate::authorize('viewAny', [Appointment::class, $current_team]);

            $request->validate([
                'date' => ['nullable', 'date_format:Y-m-d'],
                'ids' => ['nullable', 'array'],
                'ids.*' => ['integer'],
                'print' => ['nullable', Rule::enum(AppointmentPrint::class)],
            ]);

            $print = $request->enum('print', AppointmentPrint::class) ?? AppointmentPrint::Sheets;
            $dayAppointments = fn () => $current_team->appointments()
                ->scheduledOn($request->date('date', 'Y-m-d') ?? today())
                ->when($request->array('ids'), fn ($query, array $ids) => $query->whereKey($ids))
                ->with('appointmentType')
                ->orderBy('received_at');

            $sheetAppointments = $print->printsSheets() ? $dayAppointments()->waitingForRecord()->get() : new Collection;
            $listedAppointments = $print->printsList() ? $dayAppointments()->inPerson()->get() : new Collection;

            abort_if($sheetAppointments->isEmpty() && $listedAppointments->isEmpty(), 404);

            return $buildAttendanceSheets->handle($current_team, $sheetAppointments, $listedAppointments);
        })->name('appointments.attendance-sheets');

        Route::get('appointments/{appointment}/attendance-sheet', function (Team $current_team, Appointment $appointment, BuildAttendanceSheets $buildAttendanceSheets) {
            Gate::authorize('printAttendanceSheet', $appointment);

            return $buildAttendanceSheets->handle($current_team, $appointment->newCollection([$appointment]));
        })->name('appointments.attendance-sheet');

        Route::get('appointments/{appointment}/remote-pass-sheet', function (Team $current_team, Appointment $appointment, BuildRemotePassSheet $buildRemotePassSheet) {
            Gate::authorize('printRemotePassSheet', $appointment);

            return $buildRemotePassSheet->handle($current_team, $appointment);
        })->name('appointments.remote-pass-sheet');

        Route::livewire('library/books', 'pages::library.books.index')->name('library.books.index');
        Route::livewire('library/books/create', 'pages::library.books.create')->name('library.books.create');
        Route::livewire('library/books/{book}', 'pages::library.books.show')->name('library.books.show');
        Route::livewire('library/books/{book}/edit', 'pages::library.books.edit')->name('library.books.edit');

        Route::livewire('library/loans', 'pages::library.loans.index')->name('library.loans.index');
        Route::livewire('library/loans/create', 'pages::library.loans.create')->name('library.loans.create');

        Route::middleware(EnsureTeamMembership::class.':admin')
            ->prefix('settings')
            ->name('team-settings.')
            ->group(function () {
                Route::livewire('center', 'pages::team-settings.profile')->name('profile');
                Route::livewire('members', 'pages::team-settings.members')->name('members');
                Route::livewire('appointment-types', 'pages::catalogs.appointment-types')->name('appointment-types');
                Route::livewire('appointment-calendar', 'pages::catalogs.appointment-calendar')->name('appointment-calendar');
                Route::livewire('catalogs/{catalog}', 'pages::catalogs.index')->name('catalogs');
                Route::livewire('attendance-sheet', 'pages::team-settings.attendance-sheet')->name('attendance-sheet');
                Route::livewire('library/{libraryCatalog}', 'pages::catalogs.index')->name('library-catalogs');
                Route::livewire('loan-rules', 'pages::library.settings')->name('loan-rules');
            });
    });

require __DIR__.'/settings.php';
