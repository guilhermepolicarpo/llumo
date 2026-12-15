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
     * Words left out when comparing names word by word: titles and the particles between surnames.
     *
     * @var list<string>
     */
    private const array IGNORED_WORDS = ['sr', 'sra', 'srta', 'jr', 'junior', 'neto', 'filho', 'filha', 'dr', 'dra', 'de', 'da', 'do', 'das', 'dos', 'e'];

    /**
     * Words shorter than this must match exactly when comparing names word by word.
     */
    private const int MIN_WORD_LENGTH_FOR_TYPO = 5;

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

        $firstLetters = mb_substr(self::significantWords($name)[0] ?? Str::before(Str::squish($name), ' '), 0, 3);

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
     * Get the words of a name that tell people apart, normalized, without titles, particles or punctuation.
     *
     * @return list<string>
     */
    private static function significantWords(string $name): array
    {
        $words = preg_split('/[^a-z]+/', self::normalizedName($name), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($words, fn (string $word): bool => ! in_array($word, self::IGNORED_WORDS, true)));
    }

    /**
     * Determine whether every significant word of the shorter name is in the longer one, a letter off at most
     * in long words, so "Joaquim Toledo Marinho" matches "Sr. Joaquin Toledo Marinho Jr.". The first words must
     * match, and the shorter name needs two words, so a shared surname alone is not enough.
     */
    private static function wordsAreClose(string $first, string $second): bool
    {
        [$shorter, $longer] = collect([self::significantWords($first), self::significantWords($second)])
            ->sortBy(fn (array $words): int => count($words))
            ->values()
            ->all();

        if (count($shorter) < 2 || ! self::wordMatches($shorter[0], $longer[0])) {
            return false;
        }

        return collect($shorter)->every(fn (string $word): bool => collect($longer)->contains(fn (string $other): bool => self::wordMatches($word, $other)));
    }

    /**
     * Determine whether two normalized words are the same, or one letter apart when long enough.
     */
    private static function wordMatches(string $word, string $other): bool
    {
        return $word === $other
            || (min(strlen($word), strlen($other)) >= self::MIN_WORD_LENGTH_FOR_TYPO && levenshtein($word, $other) <= 1);
    }

    /**
     * Determine whether two normalized names are the same, a couple of typos apart when long enough, or close
     * word by word.
     */
    private static function namesAreClose(string $first, string $second): bool
    {
        if ($first === $second || self::wordsAreClose($first, $second)) {
            return true;
        }

        if (min(strlen($first), strlen($second)) < self::MIN_LENGTH_FOR_TYPOS) {
            return false;
        }

        return levenshtein($first, $second) <= 2;
    }
}
