<?php

namespace App\Actions\AssistedPeople;

use App\Enums\AppointmentStatus;
use App\Models\AssistedPerson;
use App\Models\Team;
use App\Rules\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class FindPossibleDuplicates
{
    /**
     * The most possible duplicates returned.
     */
    public const int LIMIT = 5;

    /**
     * Names shorter than this, once normalized, must match exactly: a couple of letters apart is already
     * another name, as with "Ana" and "Eva".
     */
    private const int MIN_LENGTH_FOR_TYPOS = 10;

    /**
     * Find the team's active assisted people who may be the person about to be registered: those whose name
     * differs only by accents, case, doubled letters or a couple of typos, as "Priscila" and "Priscilla", and
     * those with both the same birth date and the same phone. A shared phone alone is not enough, since
     * families often register the same one.
     *
     * @return Collection<int, AssistedPerson>
     */
    public function handle(Team $team, string $name, ?string $birthDate, ?string $phone): Collection
    {
        $normalizedName = self::normalizedName($name);
        $phoneDigits = Phone::digits($phone);
        $birthDate = $birthDate ?: null;

        if ($normalizedName === '') {
            return new Collection;
        }

        $firstLetters = mb_substr(Str::before(Str::squish($name), ' '), 0, 3);

        return $team->assistedPeople()
            ->withCount(['appointments as completed_appointments_count' => fn (Builder $query) => $query->where('status', AppointmentStatus::Completed)])
            ->where(function (Builder $query) use ($firstLetters, $phoneDigits, $birthDate): void {
                $query->where(fn (Builder $query) => $query->matchingName($firstLetters))
                    ->when($phoneDigits !== null && $birthDate !== null, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                        ->where('phone', $phoneDigits)
                        ->whereDate('birth_date', $birthDate)));
            })
            ->orderBy('name')
            ->get()
            ->filter(fn (AssistedPerson $person): bool => self::namesAreClose($normalizedName, self::normalizedName($person->name))
                || ($phoneDigits !== null && $birthDate !== null
                    && $person->phone === $phoneDigits
                    && $person->birth_date?->toDateString() === $birthDate))
            ->take(self::LIMIT)
            ->values();
    }

    /**
     * Reduce a name to what tells it apart: no accents, case or repeated spaces, and doubled letters written once.
     */
    private static function normalizedName(string $name): string
    {
        return (string) preg_replace('/(\p{L})\1+/u', '$1', Str::lower(Str::ascii(Str::squish($name))));
    }

    /**
     * Determine whether two normalized names are the same, or a couple of typos apart when long enough.
     */
    private static function namesAreClose(string $first, string $second): bool
    {
        if ($first === $second) {
            return true;
        }

        if (min(strlen($first), strlen($second)) < self::MIN_LENGTH_FOR_TYPOS) {
            return false;
        }

        return levenshtein($first, $second) <= 2;
    }
}
