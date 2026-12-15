<?php

namespace App\Actions\AssistedPeople;

use App\Concerns\ComparesNames;
use App\Models\AssistedPerson;
use App\Models\Team;
use App\Rules\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class FindPossibleDuplicates
{
    use ComparesNames;

    /**
     * The most possible duplicates returned.
     */
    public const int LIMIT = 5;

    /**
     * Whole names shorter than this, once normalized, must match exactly: a couple of letters apart is already
     * another name, as with "Ana" and "Eva". Longer ones may be up to two letters apart.
     */
    private const int MIN_LENGTH_FOR_TYPOS = 10;

    /**
     * Words left out when comparing names word by word: titles and the particles between surnames.
     *
     * @var list<string>
     */
    private const array IGNORED_WORDS = ['sr', 'sra', 'srta', 'jr', 'junior', 'neto', 'filho', 'filha', 'dr', 'dra', 'de', 'da', 'do', 'das', 'dos', 'e'];

    /**
     * Words shorter than this must match exactly when comparing names word by word; longer ones may be one
     * letter apart.
     */
    private const int MIN_WORD_LENGTH_FOR_TYPO = 5;

    /**
     * Find the team's active assisted people who may be the person about to be registered: those whose name
     * differs only by accents, case, doubled letters, titles or a few typos, as "Priscila" and "Priscilla", and
     * those with both the same birth date and the same phone. A shared phone alone is not enough, since
     * families often register the same one. The matches come with their completed appointments counted.
     *
     * @return Collection<int, AssistedPerson>
     */
    public function handle(Team $team, string $name, ?string $birthDate, ?string $phone): Collection
    {
        $normalizedName = $this->normalizedName($name);
        $words = $this->significantWords($normalizedName);
        $phoneDigits = Phone::digits($phone);
        $birthDate = $birthDate ?: null;
        $comparesPhoneAndBirthDate = $phoneDigits !== null && $birthDate !== null;

        if ($normalizedName === '') {
            return new Collection;
        }

        $firstLetters = mb_substr($words[0] ?? $normalizedName, 0, 3);

        return $team->assistedPeople()
            ->where(function (Builder $query) use ($firstLetters, $comparesPhoneAndBirthDate, $phoneDigits, $birthDate): void {
                $query->where(fn (Builder $query) => $query->matchingName($firstLetters))
                    ->when($comparesPhoneAndBirthDate, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                        ->where('phone', $phoneDigits)
                        ->whereDate('birth_date', $birthDate)));
            })
            ->orderBy('name')
            ->get()
            ->filter(fn (AssistedPerson $person): bool => $this->namesAreClose($normalizedName, $words, $person->name)
                || ($comparesPhoneAndBirthDate
                    && $person->phone === $phoneDigits
                    && $person->birth_date?->toDateString() === $birthDate))
            ->take(self::LIMIT)
            ->values()
            ->loadCount('completedAppointments');
    }

    /**
     * Reduce a name to what tells it apart: the shared name key, with doubled letters written once.
     */
    private function normalizedName(string $name): string
    {
        return (string) preg_replace('/(\p{L})\1+/u', '$1', $this->nameKey($name));
    }

    /**
     * Get the words of a normalized name that tell people apart, without titles, particles or punctuation.
     *
     * @return list<string>
     */
    private function significantWords(string $normalizedName): array
    {
        $words = preg_split('/[^a-z]+/', $normalizedName, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_diff($words, self::IGNORED_WORDS));
    }

    /**
     * Determine whether the typed name, already normalized and split into words, is close to another name:
     * the same, a couple of typos apart when long enough, or close word by word.
     *
     * @param  list<string>  $words
     */
    private function namesAreClose(string $normalizedName, array $words, string $otherName): bool
    {
        $otherNormalizedName = $this->normalizedName($otherName);

        if ($normalizedName === $otherNormalizedName || $this->wordsAreClose($words, $this->significantWords($otherNormalizedName))) {
            return true;
        }

        return min(strlen($normalizedName), strlen($otherNormalizedName)) >= self::MIN_LENGTH_FOR_TYPOS
            && levenshtein($normalizedName, $otherNormalizedName) <= 2;
    }

    /**
     * Determine whether every word of the shorter name is in the longer one, a letter off at most in long
     * words, so "Joaquim Toledo Marinho" matches "Sr. Joaquin Toledo Marinho Jr.". The first words must
     * match, and the shorter name needs two words, so a shared surname alone is not enough.
     *
     * @param  list<string>  $shorter
     * @param  list<string>  $longer
     */
    private function wordsAreClose(array $shorter, array $longer): bool
    {
        if (count($shorter) > count($longer)) {
            [$shorter, $longer] = [$longer, $shorter];
        }

        if (count($shorter) < 2 || ! $this->wordMatches($shorter[0], $longer[0])) {
            return false;
        }

        foreach ($shorter as $word) {
            if (! array_any($longer, fn (string $other): bool => $this->wordMatches($word, $other))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Determine whether two normalized words are the same, or one letter apart when long enough.
     */
    private function wordMatches(string $word, string $other): bool
    {
        return $word === $other
            || (min(strlen($word), strlen($other)) >= self::MIN_WORD_LENGTH_FOR_TYPO && levenshtein($word, $other) <= 1);
    }
}
