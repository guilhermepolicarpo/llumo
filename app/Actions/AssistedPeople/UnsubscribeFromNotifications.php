<?php

namespace App\Actions\AssistedPeople;

use App\Models\AssistedPerson;

class UnsubscribeFromNotifications
{
    /**
     * Stop sending notifications to the assisted person, as they asked from a message they received.
     */
    public function handle(AssistedPerson $assistedPerson): void
    {
        $assistedPerson->update(['receives_notifications' => false]);
    }
}
