<?php

namespace App\Concerns;

use App\Models\AppointmentType;
use App\Models\Team;
use Illuminate\Support\Facades\Auth;

trait FindsTeamAppointmentTypes
{
    /**
     * Find one of the current team's appointment types, with the team already set for the policy checks.
     */
    private function findAppointmentType(?int $appointmentTypeId): AppointmentType
    {
        $team = $this->team();

        return $team->appointmentTypes()->findOrFail($appointmentTypeId)->setRelation('team', $team);
    }

    private function team(): Team
    {
        return Auth::user()->currentTeam;
    }
}
