<?php

namespace App\Concerns;

use App\Actions\AssistedPeople\CreateAssistedPerson;
use App\Actions\AssistedPeople\FindPossibleDuplicates;
use App\Models\AssistedPerson;
use App\Rules\AssistedPersonRules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

trait InteractsWithAssistedPersonForm
{
    public string $name = '';

    public string $birthDate = '';

    public string $phone = '';

    public string $email = '';

    public bool $receivesNotifications = true;

    /**
     * The existing assisted people who may be the one being registered, shown before creating a duplicate.
     * While they are shown, creating anyway is accepted; changing the name, birth date or phone clears them,
     * so the form is checked again.
     *
     * @var list<array{id: int, name: string, details: string}>
     */
    public array $possibleDuplicates = [];

    public function updatedName(): void
    {
        $this->possibleDuplicates = [];
    }

    public function updatedBirthDate(): void
    {
        $this->possibleDuplicates = [];
    }

    public function updatedPhone(): void
    {
        $this->possibleDuplicates = [];
    }

    /**
     * Authorize, validate and register the assisted person in the current team, unless they may already be
     * registered and the user has not chosen to create anyway: then keep the possible duplicates to show and
     * return null.
     */
    protected function storeAssistedPerson(CreateAssistedPerson $createAssistedPerson, FindPossibleDuplicates $findPossibleDuplicates, bool $createAnyway): ?AssistedPerson
    {
        $team = Auth::user()->currentTeam;

        Gate::authorize('create', [AssistedPerson::class, $team]);

        $validated = $this->validate(AssistedPersonRules::all());

        if (! $createAnyway || $this->possibleDuplicates === []) {
            $this->possibleDuplicates = $findPossibleDuplicates
                ->handle($team, $validated['name'], $validated['birthDate'], $validated['phone'])
                ->map(fn (AssistedPerson $person): array => [
                    'id' => $person->id,
                    'name' => $person->name,
                    'details' => collect([$person->identifying_details, $person->completed_appointments_summary])->filter()->implode(' · '),
                ])
                ->all();

            if ($this->possibleDuplicates !== []) {
                return null;
            }
        }

        return $createAssistedPerson->handle($team, $this->assistedPersonAttributes($validated));
    }

    /**
     * Map validated form data to the attribute shape expected by the create/update actions.
     *
     * @param  array<string, mixed>  $validated
     * @return array{name: string, birth_date: ?string, phone: ?string, email: ?string,
     *              receives_notifications: bool, postal_code: ?string, street: ?string, number: ?string, complement: ?string,
     *              district: ?string, city: ?string, state: ?string}
     */
    protected function assistedPersonAttributes(array $validated): array
    {
        return [
            'name' => $validated['name'],
            'birth_date' => $validated['birthDate'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'receives_notifications' => $validated['receivesNotifications'],
            'postal_code' => $validated['postalCode'],
            'street' => $validated['street'],
            'number' => $validated['number'],
            'complement' => $validated['complement'],
            'district' => $validated['district'],
            'city' => $validated['city'],
            'state' => $validated['state'],
        ];
    }
}
