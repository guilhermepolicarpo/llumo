<?php

namespace App\Concerns;

use App\Actions\AssistedPeople\FindPossibleDuplicates;
use App\Models\AssistedPerson;
use App\Models\Team;

trait InteractsWithAssistedPersonForm
{
    public string $name = '';

    public string $birthDate = '';

    public string $phone = '';

    public string $email = '';

    public bool $receivesNotifications = true;

    /**
     * The existing assisted people who may be the one being registered, shown before creating a duplicate.
     *
     * @var list<array{id: int, name: string, details: string, history: string}>
     */
    public array $possibleDuplicates = [];

    /**
     * The name, birth date and phone the possible duplicates were found for: creating anyway is only accepted
     * while they stay the same, so a changed form is checked again.
     */
    public ?string $duplicatesCheckedFor = null;

    /**
     * Look for existing assisted people who may be the one being registered and keep them to show, unless the
     * user already saw them for these same details and chose to create anyway.
     *
     * @param  array<string, mixed>  $validated
     */
    protected function hasPossibleDuplicates(FindPossibleDuplicates $findPossibleDuplicates, Team $team, array $validated, bool $createAnyway): bool
    {
        $checkedFor = json_encode([$validated['name'], $validated['birthDate'], $validated['phone']]) ?: null;

        if ($createAnyway && $checkedFor === $this->duplicatesCheckedFor) {
            return false;
        }

        $this->duplicatesCheckedFor = $checkedFor;
        $this->possibleDuplicates = $findPossibleDuplicates
            ->handle($team, $validated['name'], $validated['birthDate'], $validated['phone'])
            ->map(fn (AssistedPerson $person): array => [
                'id' => $person->id,
                'name' => $person->name,
                'details' => collect([
                    $person->birth_date ? __('Born on :date', ['date' => $person->birth_date->format('d/m/Y')]) : null,
                    $person->formatted_phone,
                ])->filter()->implode(' · '),
                'history' => trans_choice('{0} No completed appointments|{1} :count completed appointment|[2,*] :count completed appointments', (int) $person->completed_appointments_count),
            ])
            ->all();

        return $this->possibleDuplicates !== [];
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
