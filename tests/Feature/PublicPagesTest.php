<?php

use Inertia\Testing\AssertableInertia as Assert;

it('shows the public information page to guests', function (string $path, string $component): void {
    $this->get($path)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    'about' => ['/about', 'About'],
    'privacy policy' => ['/privacy-policy', 'PrivacyPolicy'],
    'refund policy' => ['/refund-policy', 'RefundPolicy'],
    'terms and conditions' => ['/terms-conditions', 'TermsConditions'],
]);

it('lets a guest open the backtest methodology with working topic and formula anchors', function (): void {
    $response = $this->get('/backtests/methodology');

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Backtests/Methodology')
            ->has('sections.0.entries.0.example'));

    $sections = collect($response->inertiaProps('sections'));
    $entries = $sections->pluck('entries')->flatten(1);
    $anchors = $sections->pluck('id')->concat($entries->pluck('id'));

    expect($anchors->duplicates())->toBeEmpty()
        ->and($anchors)->toContain('cagr', 'drawdown', 'execution-price', 'equal-weight', 'exports');
});
