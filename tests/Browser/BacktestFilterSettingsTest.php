<?php

use App\Actions\Backtest\StartBacktestRunAction;
use App\Models\Backtest;
use App\Models\Screen;
use App\Models\User;

it('edits entry and exit rules with relative liquidity and a bounded period on mobile', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $backtest = Backtest::factory()->for($user)->create(['ignore_above_beta' => 1.25]);
    $this->actingAs($user);

    $page = visit('/backtests/'.$backtest->id.'?tab=settings')->resize(390, 844)
        ->assertDisabled('end_date')->uncheck('use_latest_date')->fill('end_date', '2019-12-31')
        ->uncheck('apply_worst_rank_held')->assertDisabled('worst_rank_held')
        ->click('Relative liquidity')->fill('liquidity_top_percent', '35')
        ->check('use_liquidity_floor')->fill('liquidity_floor', '2500000')
        ->assertChecked('ignore_above_beta_entry')->uncheck('ignore_above_beta_exit')
        ->press('#backtest-section-ema > button')->click('Apply EMA Filters')
        ->check('above_ema_50_entry')->check('above_ema_200_exit')
        ->press('Save')->assertSee('Settings saved.')->refresh()
        ->assertValue('end_date', '2019-12-31')->assertDisabled('worst_rank_held')
        ->assertValue('liquidity_top_percent', '35')->assertValue('liquidity_floor', '2500000')
        ->assertChecked('ignore_above_beta_entry')->assertNotChecked('ignore_above_beta_exit')
        ->assertChecked('above_ema_50_entry')->assertNotChecked('above_ema_50_exit')
        ->assertNotChecked('above_ema_200_entry')->assertChecked('above_ema_200_exit')
        ->assertNoJavaScriptErrors();
    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue()
        ->and($backtest->refresh()->filter_scopes)->toEqual([
            'ignore_above_beta' => 'entry', 'above_ema_50' => 'entry', 'above_ema_200' => 'exit',
        ]);

    $page->check('use_latest_date')->click('Fixed traded value')->check('apply_worst_rank_held')
        ->check('ignore_above_beta_exit')->uncheck('above_ema_50_entry')->uncheck('above_ema_200_exit')
        ->press('Save')->assertSee('Settings saved.')->assertNoJavaScriptErrors();
    expect($backtest->refresh()->end_date)->toBeNull()
        ->and($backtest->liquidity_top_percent)->toBeNull()->and($backtest->liquidity_floor)->toBeNull()
        ->and($backtest->filter_scopes)->toBeNull()->and($backtest->apply_worst_rank_held)->toBeTrue();
});

it('shows the saved liquidity history on the results page', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $backtest = Backtest::factory()->for($user)->create(['start_date' => '2024-01-08', 'liquidity_top_percent' => 50]);
    foreach (['2024-01-08', '2024-01-09'] as $date) {
        createScreenResultRow('A', 'A', $date);
        createScreenResultRow('B', 'B', $date, ['median_volume_one_year' => 5000]);
    }
    app(StartBacktestRunAction::class)->execute($backtest);
    $this->actingAs($user);
    visit('/backtests/'.$backtest->id)->assertSee('Historical liquidity cutoff')
        ->assertSee('1 of 2 qualify')->click('View all decision dates')
        ->assertSee('₹2,00,00,000')->assertNoJavaScriptErrors();
});

it('previews and saves the new rebalance controls across frequency changes', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $backtest = Backtest::factory()->for($user)->create(['start_date' => '2024-05-01', 'rebalance_day' => 20]);
    $this->actingAs($user);

    $page = visit('/backtests/'.$backtest->id.'?tab=settings')->resize(390, 844)
        ->assertMissing('[name="rebalance_month"]')
        ->select('rebalance_frequency', 'quarterly')->assertSelected('rebalance_month', '5')
        ->select('rebalance_month', '10')->select('rebalance_frequency', 'monthly')->assertEnabled('Duplicate')
        ->select('rebalance_frequency', 'quarterly')
        ->select('rebalance_month', '10')->fill('rebalance_day', '10')
        ->assertSee('Every 3 months from 10 October. The first scheduled date is 10 October 2024.')
        ->press('Save')->assertSee('Settings saved.')->refresh()
        ->assertSelected('rebalance_frequency', 'quarterly')->assertSelected('rebalance_month', '10')->assertValue('rebalance_day', '10')
        ->select('rebalance_frequency', 'six_monthly')->assertSee('Every 6 months from 10 October')
        ->select('rebalance_frequency', 'yearly')->assertSee('Every year on 10 October')
        ->select('rebalance_frequency', 'fortnightly')->assertMissing('[name="rebalance_month"]')
        ->assertSelected('rebalance_day', '1')->select('rebalance_day', '2')
        ->assertSee('Every other Tuesday. The first scheduled date is 7 May 2024.')
        ->press('Save')->assertSee('Settings saved.')->refresh()
        ->assertSelected('rebalance_frequency', 'fortnightly')->assertSelected('rebalance_day', '2')
        ->assertNoJavaScriptErrors();

    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue()
        ->and($backtest->fresh()->rebalance_frequency->value)->toBe('fortnightly');
});

it('sets the start date from the universe and the latest active filter limit', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $backtest = Backtest::factory()->for($user)->create();
    $this->actingAs($user);
    $page = visit('/backtests/'.$backtest->id.'?tab=settings')
        ->select('index', 'nifty_200')->assertValue('start_date', '2014-01-01')
        ->assertAttribute('#start-date-input', 'min', '2014-01-01')
        ->assertSeeIn('[data-test="universe-start-date-notice"]', '01 Jan 2014')
        ->press('#backtest-section-valuation > button')->click('Apply Market Cap Filter')
        ->assertValue('start_date', '2024-03-01')->assertAttribute('#start-date-input', 'min', '2024-03-01')
        ->fill('marketcap_from', '1000')->fill('marketcap_to', '20000')
        ->click('Apply P/E Filter')->fill('price_to_earnings_from', '5')->fill('price_to_earnings_to', '25')
        ->select('index', 'nifty_total_market')->assertValue('start_date', '2024-11-01')
        ->select('index', 'nifty_1000')->assertValue('start_date', '2026-11-16')
        ->assertAttribute('#start-date-input', 'min', '2026-11-16')
        ->select('index', 'nifty_midcap_150')->assertValue('start_date', '2024-03-01')
        ->press('Save')->assertSee('Settings saved.')->assertNoJavaScriptErrors();
    expect($backtest->fresh()->apply_marketcap)->toBeTrue()->and($backtest->fresh()->apply_pe)->toBeTrue()
        ->and($backtest->fresh()->start_date->toDateString())->toBe('2024-03-01');
    $page->click('Apply Market Cap Filter')->click('Apply P/E Filter')
        ->assertAttribute('#start-date-input', 'min', '2017-07-31')
        ->fill('start_date', '2017-07-30');
    expect($page->script('document.querySelector("#start-date-input").validity.rangeUnderflow'))->toBeTrue();
});

it('offers unique ETF selection only for the ETF universe and saves the choice', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $backtest = Backtest::factory()->for($user)->create();
    $this->actingAs($user);
    visit('/backtests/'.$backtest->id.'?tab=settings')->resize(390, 844)
        ->assertDontSee('One ETF per underlying index')->select('index', 'etf')
        ->click('One ETF per underlying index')->press('Save')->assertSee('Settings saved.')
        ->assertNoJavaScriptErrors();
    expect($backtest->fresh()->unique_etf_per_index)->toBeTrue();
});

it('applies screen EMA rules and displays them in the saved summary', function () {
    $screen = Screen::factory()->create();
    createScreenResultRow('ABOVE', 'Above', '2026-07-31', ['ema_50' => 90]);
    createScreenResultRow('BELOW', 'Below', '2026-07-31', ['ema_50' => 110]);
    $this->actingAs($screen->user);
    visit('/screens/'.$screen->id.'/edit')->assertSee('ABOVE')->assertSee('BELOW')
        ->click('#screen-tab-rules')->press('Exponential Moving Average Filters')
        ->click('Apply Exponential Moving Average Filters')->click('Above 50-day EMA')
        ->press('Save and Apply')->assertSee('Changes saved. Results updated.')
        ->assertSee('ABOVE')->assertMissing('a[href="/instruments/BELOW"]')->assertSee('EMA filters on')
        ->assertNoJavaScriptErrors();
    expect($screen->fresh()->apply_ema)->toBeTrue()->and($screen->fresh()->above_ema_50)->toBeTrue();
});
