<?php

use App\Models\Backtest;
use App\Models\User;

it('saves the weighting option and displays its formula', function (string $weightage, string $example, string $label) {
    $user = User::factory()->create(['is_paid' => true]);
    $backtest = Backtest::factory()->create(['user_id' => $user->id]);
    loginAs($user->email);

    $page = visit('/backtests/'.$backtest->id.'?tab=settings')
        ->select('weightage', $weightage)
        ->assertSee($example)
        ->assertSee('Replacement purchases select stocks not already held.')
        ->press('Save')
        ->assertSee('Settings saved.')
        ->refresh()
        ->assertValue('weightage', $weightage)
        ->assertNoJavaScriptErrors();

    expect($backtest->refresh()->weightage->value)->toBe($weightage);

    $page->click('Results')->assertSee($label)->assertNoJavaScriptErrors();
})->with([
    ['rank_weighted', '54.5%, 27.3%, and 18.2%', 'Rank Weighted · 1 / rank · Rebalanced'],
    ['price_weighted', '90.91% and 9.09%', 'Price Weighted · Unadjusted close · Rebalanced'],
]);

it('previews, saves and removes a decimal weight cap on mobile', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $backtest = Backtest::factory()->for($user)->create(['max_stocks_to_hold' => 10]);
    $this->actingAs($user);

    $page = visit('/backtests/'.$backtest->id.'?tab=settings')->resize(390, 844)
        ->assertNotChecked('apply_max_stock_weight')->assertDisabled('max_stock_weight')
        ->check('apply_max_stock_weight')->assertValue('max_stock_weight', '10')
        ->fill('max_stock_weight', '')->press('Save')
        ->assertSee('Enter a maximum weight per stock or turn off the limit.')
        ->fill('max_stock_weight', '7.5')->assertSee('At least 25% stays in cash.')
        ->assertDontSee('Enter a maximum weight per stock or turn off the limit.')
        ->assertSee('Trim only positions above the limit.')
        ->select('weightage', 'inverse_volatility')->assertSee('using the selected weights.')
        ->fill('max_stocks_to_hold', '20')->assertDontSee('At least 25% stays in cash.')
        ->press('Save')->assertSee('Settings saved.')->refresh()
        ->assertChecked('apply_max_stock_weight')->assertValue('max_stock_weight', '7.50')
        ->assertNoJavaScriptErrors();
    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue()
        ->and($backtest->refresh()->max_stock_weight)->toBe('7.50');

    $page->click('Results')->assertSee('Max 7.5% per stock at rebalance')
        ->click('Settings')->uncheck('apply_max_stock_weight')
        ->press('Save')->assertSee('Settings saved.')->assertNoJavaScriptErrors();
    expect($backtest->refresh()->max_stock_weight)->toBeNull();
});
