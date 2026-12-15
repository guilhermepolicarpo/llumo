<?php

namespace App\Actions\AssistedPeople;

use App\Models\AssistedPerson;

class RestoreAssistedPerson
{
    /**
     * Bring a deleted assisted person back, with the appointments and loans that stayed linked to them.
     */
    public function handle(AssistedPerson $assistedPerson): void
    {
        $assistedPerson->restore();
    }
}
