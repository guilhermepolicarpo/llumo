<?php

namespace App\Actions\AssistedPeople;

use App\Concerns\NormalizesAssistedPersonAttributes;
use App\Models\AssistedPerson;
use App\Models\Team;

class CreateAssistedPerson
{
    use NormalizesAssistedPersonAttributes;

    /**
     * Create a new assisted person for the given team.
     *
     * @param  array{name: string, birth_date?: ?string, phone?: ?string, email?: ?string,
     *              receives_notifications?: bool, postal_code?: ?string, street?: ?string, number?: ?string, complement?: ?string,
     *              district?: ?string, city?: ?string, state?: ?string}  $attributes
     */
    public function handle(Team $team, array $attributes): AssistedPerson
    {
        return $team->assistedPeople()->create($this->attributesToPersist($attributes));
    }
}
