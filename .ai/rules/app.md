---
paths:
  - 'app/**'
---

# App

## Domain events only when a fact has independent reactions
Cross-component communication between Livewire components uses Livewire's own `$this->dispatch('name')` paired with `#[On('name')]` listener methods, not PHP events. Actions dispatch a domain event (`app/Events/<Area>/`, listeners in `app/Listeners/`, auto-discovered — no manual registration) when a business fact has side effects independent of the action's own job, such as notifying the assisted person, or when those side effects must only run once the transaction commits (implement `ShouldDispatchAfterCommit`). When a reaction is part of the action's own job, call it directly instead of dispatching an event.

## Dates: CarbonImmutable + now() helper
`AppServiceProvider` calls `Date::use(CarbonImmutable::class)`, so all date helpers return immutable instances app-wide. Use the `now()`/`today()` helpers for construction rather than `Carbon::now()`/`Carbon::` static calls.

## Appointment timestamps record data entry, not the session
Centers run sessions on paper: the mentor fills the form in the room and the front desk enters it afterwards. On `Appointment`, only `received_at` is real (the front desk clicks "Receber" on arrival). `started_at` and `finished_at` are when the session was entered into the system, so never show their difference as session length or waiting time; show them as discreet entry records. `attendant_id` is the front-desk user who clicked "Atender"; whoever actually attended is `AppointmentRecord::mentor` (`mentor_id`), so prefer the mentor in any screen. "Aguardando" may show while the person is already in the room. This applies to views and PDFs that display appointments too.
