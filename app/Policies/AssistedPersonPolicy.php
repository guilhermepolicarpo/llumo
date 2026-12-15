<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\AssistedPerson;
use App\Models\Team;
use App\Models\User;

class AssistedPersonPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user, Team $team): bool
    {
        return $user->belongsToTeam($team);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, Team $team): bool
    {
        return $user->belongsToTeam($team);
    }

    /**
     * Determine whether the user can view the model and its appointment history.
     */
    public function view(User $user, AssistedPerson $assistedPerson): bool
    {
        return $this->belongsToPersonsTeam($user, $assistedPerson);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, AssistedPerson $assistedPerson): bool
    {
        return $this->belongsToPersonsTeam($user, $assistedPerson);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, AssistedPerson $assistedPerson): bool
    {
        return $this->belongsToPersonsTeam($user, $assistedPerson);
    }

    /**
     * Determine whether the user can restore the deleted model.
     */
    public function restore(User $user, AssistedPerson $assistedPerson): bool
    {
        return $this->belongsToPersonsTeam($user, $assistedPerson);
    }

    /**
     * Determine whether the user can merge another registration of the same person into this one, which moves
     * their whole history: only owners and admins may.
     */
    public function merge(User $user, AssistedPerson $assistedPerson): bool
    {
        return $this->belongsToPersonsTeam($user, $assistedPerson) && $this->mergeAny($user, $assistedPerson->team);
    }

    /**
     * Determine whether the user can merge registrations in the team at all, to point them to the merge.
     */
    public function mergeAny(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::MergeAssistedPeople);
    }

    /**
     * Determine whether the user belongs to the assisted person's team.
     */
    private function belongsToPersonsTeam(User $user, AssistedPerson $assistedPerson): bool
    {
        return $user->belongsToTeam($assistedPerson->team);
    }
}
