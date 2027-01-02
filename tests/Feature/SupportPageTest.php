<?php

use Illuminate\Support\Facades\Blade;

test('an installation without the support page does not serve it, cache its absence or link to it', function () {
    $response = $this->get(route('support'))->assertNotFound();

    expect($response->headers->get('Cache-Control'))->not->toContain('public');

    $this->get(route('home'))
        ->assertOk()
        ->assertDontSeeHtml('data-test="nav-support"')
        ->assertDontSeeHtml('data-test="footer-link-support"');
});

test('the site menu and footer link to the support page when it is on', function () {
    config(['llumo.support_page' => true]);

    $response = $this->get(route('home'))->assertOk();

    expect(siteLinkHref($response, 'nav-support'))->toBe(route('support'))
        ->and(siteLinkHref($response, 'footer-link-support'))->toBe(route('support'));
});

test('the section links of the support page go back to the home page', function () {
    config(['llumo.support_page' => true]);

    $response = $this->get(route('support'))->assertOk();

    expect(siteLinkHref($response, 'nav-roadmap'))->toBe(route('home').'#roadmap')
        ->and(siteLinkHref($response, 'footer-link-roadmap'))->toBe(route('home').'#roadmap');
});

test('the support page runs no database queries and sets no cookies so the CDN can cache it', function () {
    config(['llumo.support_page' => true]);
    $this->expectsDatabaseQueryCount(0);

    $response = $this->get(route('support'))->assertOk();

    expect($response->headers->getCookies())->toBeEmpty()
        ->and($response->headers->get('Cache-Control'))->toContain('public', 'max-age=300', 's-maxage=604800');
});

test('the goal is the sum of the costs and nothing is raised before support by PIX opens', function () {
    config(['llumo.support_page' => true]);

    $response = $this->get(route('support'))
        ->assertOk()
        ->assertSee(__('Support by PIX opens soon.'))
        ->assertSee(__(':raised raised of a goal of :goal', ['raised' => "R$\u{A0}0", 'goal' => "R$\u{A0}150"]))
        ->assertDontSeeHtml('data-test="support-meter-lit-ray"');

    preg_match_all('/data-test="support-(?:cost-\w+|goal)".*?<dd[^>]*>R\$\x{A0}(\d+)<\/dd>/su', (string) $response->getContent(), $matches);

    $amounts = array_map(intval(...), $matches[1]);
    $goal = array_pop($amounts);

    expect($amounts)->toHaveCount(3)
        ->and($goal)->toBe(array_sum($amounts));
});

test('the sun lights up in proportion to what was raised', function (int $raised, int $litRays) {
    $sun = Blade::render('<x-site.support-meter :raised="$raised" :goal="160" />', ['raised' => $raised]);

    expect(substr_count($sun, 'data-test="support-meter-lit-ray"'))->toBe($litRays);
})->with([
    'nothing raised' => [0, 0],
    'part of a ray' => [50, 3],
    'goal reached' => [160, 8],
    'above the goal' => [400, 8],
]);
