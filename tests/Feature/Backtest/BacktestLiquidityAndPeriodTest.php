<?php

use App\Actions\Backtest\ApplyBacktestFiltersAction;
use App\Actions\Backtest\DuplicateBacktestAction;
use App\Actions\Backtest\RunBacktestAction;
use App\Actions\Backtest\StartBacktestRunAction;
use App\Enums\ApplyFiltersOnOptionEnum;
use App\Models\Backtest;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('calculates liquidity from historical members before strategy filters, rounds up and includes ties', function () {
    $date = '2024-01-08';
    foreach ([100, 80, 80, 50, 30, 0, null] as $i => $volume) {
        createScreenResultRow('S'.$i, 'Share', $date, [
            'median_volume_one_year' => $volume, 'beta' => $i === 0 ? 2 : 1, 'sharpe_return_one_year' => $i === 0 ? null : 4,
        ]);
    }
    createScreenResultRow('OTHER', 'Other', $date, ['is_nifty_allcap' => false, 'median_volume_one_year' => 1000]);
    $bt = Backtest::factory()->make(['liquidity_top_percent' => 30, 'ignore_above_beta' => 1.25]);
    $action = app(ApplyBacktestFiltersAction::class);

    $decision = $action->forDecision($bt, $date);
    expect($decision['liquidity'])->toBe(['date' => $date, 'cutoff' => 80, 'effective' => 80, 'qualifying' => 3, 'universe' => 5])
        ->and($decision['stocks']->pluck('symbol')->all())->toBe(['S1', 'S2']);
    $bt->liquidity_top_percent = 100;
    expect($action->execute($bt, $date)->pluck('symbol')->all())->toBe(['S1', 'S2', 'S3', 'S4']);
    $bt->liquidity_floor = 90;
    $decision = $action->forDecision($bt, $date);
    expect($decision['stocks'])->toBeEmpty()->and($decision['liquidity']['effective'])->toBe(90)
        ->and($decision['liquidity']['qualifying'])->toBe(1);
});

it('includes members outside the first 50 ranks in the liquidity calculation', function () {
    for ($i = 1; $i <= 51; $i++) {
        createScreenResultRow('S'.$i, 'Share', '2024-01-08', [
            'sharpe_return_one_year' => 52 - $i, 'median_volume_one_year' => 1000 * $i,
        ]);
    }
    $bt = Backtest::factory()->make(['liquidity_top_percent' => 1, 'apply_filters_on' => ApplyFiltersOnOptionEnum::TOP_50]);
    $decision = app(ApplyBacktestFiltersAction::class)->forDecision($bt, '2024-01-08');
    expect($decision['liquidity']['cutoff'])->toBe(51000)
        ->and($decision['liquidity']['universe'])->toBe(51)
        ->and($decision['stocks'])->toBeEmpty();
});

it('handles a session without positive turnover without admitting zero values', function () {
    createScreenResultRow('A', 'A', '2024-01-08', ['median_volume_one_year' => 0]);
    $bt = Backtest::factory()->make(['liquidity_top_percent' => 50]);
    $result = app(ApplyBacktestFiltersAction::class)->forDecision($bt, '2024-01-08');
    expect($result['liquidity']['cutoff'])->toBeNull()->and($result['liquidity']['qualifying'])->toBe(0)
        ->and($result['stocks'])->toBeEmpty();
});

it('saves historical thresholds and uses decision-day liquidity for entries and exit reasons', function () {
    $bt = Backtest::factory()->create([
        'start_date' => '2024-01-08', 'max_stocks_to_hold' => 1, 'execute_next_trading_day' => true,
        'rebalance_frequency' => 'weekly', 'rebalance_day' => 1, 'liquidity_top_percent' => 50, 'liquidity_floor' => 150,
    ]);
    foreach (['2024-01-08', '2024-01-09', '2024-01-15', '2024-01-16'] as $date) {
        $first = in_array($date, ['2024-01-08', '2024-01-16']);
        createScreenResultRow('A', 'A', $date, ['median_volume_one_year' => $first ? 200 : 100]);
        createScreenResultRow('B', 'B', $date, ['median_volume_one_year' => $first ? 100 : 300]);
    }
    app(RunBacktestAction::class)->execute($bt);

    $snapshots = $bt->dailySnapshots()->orderBy('date')->get();
    expect($bt->trades()->orderBy('id')->pluck('symbol')->all())->toBe(['A', 'A', 'B'])
        ->and($bt->trades()->where('trade_type', 'sell')->sole()->reason)->toContain('₹300')
        ->and($snapshots[0]->liquidity)->toBeNull()
        ->and($snapshots[1]->liquidity['date'])->toBe('2024-01-08')
        ->and($snapshots[1]->liquidity['effective'])->toBe(200)
        ->and($snapshots[2]->liquidity)->toBeNull()
        ->and($snapshots[3]->liquidity['effective'])->toBe(300);
});

it('ends on the last available session and keeps positions open without filling a final decision beyond the end', function () {
    foreach (['2024-01-08', '2024-01-09', '2024-01-15', '2024-01-17'] as $date) {
        createScreenResultRow('A', 'A', $date, [
            'close_adjusted' => $date === '2024-01-17' ? 400 : 100,
            'sharpe_return_one_year' => $date >= '2024-01-15' ? 1 : 10,
        ]);
        createScreenResultRow('B', 'B', $date, ['sharpe_return_one_year' => 5]);
    }
    $bt = Backtest::factory()->create([
        'start_date' => '2024-01-07', 'end_date' => '2024-01-16', 'rebalance_frequency' => 'weekly',
        'rebalance_day' => 1, 'max_stocks_to_hold' => 1, 'worst_rank_held' => 1, 'execute_next_trading_day' => true,
    ]);
    app(StartBacktestRunAction::class)->execute($bt);
    expect($bt->dailySnapshots()->count())->toBe(3)
        ->and($bt->dailySnapshots()->latest('date')->first()->holdings_count)->toBe(1)
        ->and($bt->summaryMetrics()->sole()->getRawOriginal('end_date'))->toBe('2024-01-15')
        ->and($bt->trades()->sole()->symbol)->toBe('A')
        ->and($bt->trades()->sole()->date->toDateString())->toBe('2024-01-09');
});

it('validates the bounded calendar before replacing saved results', function () {
    $bt = Backtest::factory()->create(['start_date' => '2024-01-08', 'end_date' => '2024-01-10']);
    createScreenResultRow('A', 'A', '2024-01-08');
    createScreenResultRow('A', 'A', '2024-01-11');
    $bt->dailySnapshots()->create(['date' => '2024-01-11', 'nav' => 105, 'portfolio_value' => 0, 'cash' => 105, 'total_value' => 105, 'holdings_count' => 0]);

    expect(fn () => app(StartBacktestRunAction::class)->execute($bt))->toThrow(ValidationException::class, 'Insufficient trading data');
    expect((float) $bt->dailySnapshots()->sole()->nav)->toBe(105.0);
});

it('saves, duplicates and clears the new strategy settings and rejects unsupported options', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $bt = Backtest::factory()->for($user)->create(['start_date' => '2024-01-08']);
    $this->actingAs($user);
    $url = '/backtests/'.$bt->id;
    $settings = [
        'filter_scopes' => ['ignore_above_beta' => 'entry', 'above_ema_200' => 'exit'],
        'ignore_above_beta' => 1.25, 'apply_ema' => true, 'above_ema_200' => true,
        'apply_worst_rank_held' => false, 'end_date' => '2024-05-01', 'liquidity_top_percent' => 35, 'liquidity_floor' => 2500000,
    ];
    $this->put($url, [...$bt->toArray(), ...$settings, 'median_volume_one_year' => null, 'worst_rank_held' => null])->assertSessionHasNoErrors();
    $copy = app(DuplicateBacktestAction::class)->execute($bt->refresh());
    expect($copy->throughDate())->toBe('2024-05-01')
        ->and($copy->liquidity_top_percent)->toBe(35)->and($copy->liquidity_floor)->toBe(2500000)
        ->and($copy->median_volume_one_year)->toBe(10000000)->and($copy->worst_rank_held)->toBe(100)
        ->and($copy->apply_worst_rank_held)->toBeFalse()->and($copy->filter_scopes)->toEqual($settings['filter_scopes']);

    $this->put($url, [...$bt->toArray(), 'use_latest_date' => false, 'end_date' => null,
        'use_relative_liquidity' => true, 'liquidity_top_percent' => null, 'use_liquidity_floor' => true, 'liquidity_floor' => null,
    ])->assertSessionHasErrors(['end_date', 'liquidity_top_percent', 'liquidity_floor']);
    $this->put($url, [...$bt->toArray(), 'end_date' => '2024-01-08', 'liquidity_top_percent' => 101,
        'filter_scopes' => ['median_volume_one_year' => 'entry'], 'liquidity_floor' => -1,
    ])->assertSessionHasErrors(['end_date', 'liquidity_top_percent', 'liquidity_floor', 'filter_scopes']);
    $this->put($url, [...$bt->toArray(), 'filter_scopes' => ['above_ma_20' => 'sometimes']])
        ->assertSessionHasErrors(['filter_scopes.above_ma_20']);
    $this->put($url, [...$bt->toArray(), 'end_date' => null, 'liquidity_top_percent' => null, 'liquidity_floor' => null, 'filter_scopes' => null])
        ->assertSessionHasNoErrors();
    expect($bt->refresh()->end_date)->toBeNull()->and($bt->liquidity_top_percent)->toBeNull()->and($bt->filter_scopes)->toBeNull();
});
