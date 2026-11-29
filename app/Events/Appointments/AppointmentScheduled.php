<?php

namespace App\Events\Appointments;

use App\Models\Appointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An appointment was scheduled for an assisted person, whether by hand or as a follow-up requested by a record.
 */
class AppointmentScheduled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(public Appointment $appointment) {}
}
