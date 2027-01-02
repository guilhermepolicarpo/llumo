<?php

use App\Enums\TeamRole;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookLoan;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Create a team owned by the given user.
 *
 * @param  array<string, mixed>  $attributes
 */
function teamOwnedBy(User $user, array $attributes = []): Team
{
    $team = Team::factory()->create($attributes);

    $team->members()->attach($user, ['role' => TeamRole::Owner->value]);

    return $team;
}

/**
 * Sign in a new user holding the given role on a new team.
 *
 * @return array{0: User, 1: Team}
 */
function actingAsTeamMember(TeamRole $role): array
{
    $user = User::factory()->create();
    $team = teamOwnedBy($role === TeamRole::Owner ? $user : User::factory()->create());

    if ($role !== TeamRole::Owner) {
        $team->members()->attach($user, ['role' => $role->value]);
    }

    test()->actingAs($user);
    $user->switchTeam($team);

    return [$user, $team];
}

/**
 * Lend a copy of a new book of the team with the given title.
 *
 * @param  array<string, mixed>  $attributes
 */
function lendBookTitled(Team $team, string $title, array $attributes = []): BookLoan
{
    return BookLoan::factory()
        ->for(BookCopy::factory()->for(Book::factory()->for($team)->state(['title' => $title])), 'copy')
        ->create($attributes);
}

/**
 * Get the address of the site link carrying the given data-test attribute.
 */
function siteLinkHref(TestResponse $response, string $dataTest): string
{
    preg_match('/<a href="([^"]+)"[^>]*data-test="'.$dataTest.'"/', (string) $response->getContent(), $matches);

    return $matches[1];
}
