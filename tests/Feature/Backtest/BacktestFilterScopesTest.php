<?php

use App\Actions\Backtest\ApplyBacktestFiltersAction;
use App\Actions\Backtest\RunBacktestAction;
use App\Models\Backtest;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    $this->oldAttributeCheck = Model::preventsAccessingMissingAttributes();
    Model::preventAccessingMissingAttributes();
});

afterEach(function () {
    Model::preventAccessingMissingAttributes($this->oldAttributeCheck);
});

function scopedBacktest(array $settings = []): Backtest
{
    return Backtest::factory()->create([
        'start_date' => '2024-01-08', 'initial_capital' => 10000, 'max_stocks_to_hold' => 1,
        'rebalance_frequency' => 'weekly', 'rebalance_day' => 1, 'cash_return_rate' => 0,
        'stt_rate' => 0, 'transaction_charges_rate' => 0, 'sebi_charges_rate' => 0, 'stamp_charges_rate' => 0,
        'ignore_above_beta' => 1.25, 'filter_scopes' => ['ignore_above_beta' => 'entry'],
        ...$settings,
    ]);
}

it('keeps a beta 2 holding inside WRH, rejects new high beta names and still honours rank exits', function (bool $rankExit, bool $nextDay) {
    $backtest = scopedBacktest(['apply_worst_rank_held' => $rankExit, 'worst_rank_held' => 2, 'execute_next_trading_day' => $nextDay]);
    foreach (['2024-01-08', '2024-01-09', '2024-01-15', '2024-01-16', '2024-01-22', '2024-01-23'] as $date) {
        $later = $date >= '2024-01-15';
        $last = $date >= '2024-01-22';
        createScreenResultRow('A', 'A', $date, ['beta' => $later ? 2 : 1.25, 'sharpe_return_one_year' => $last ? 1 : ($later ? 3 : 5)]);
        createScreenResultRow('B', 'B', $date, ['sharpe_return_one_year' => 4]);
        createScreenResultRow('C', 'C', $date, ['sharpe_return_one_year' => 2]);
        createScreenResultRow('HIGH', 'HIGH', $date, ['sharpe_return_one_year' => 10, 'beta' => 2]);
    }
    app(RunBacktestAction::class)->execute($backtest);

    expect($backtest->trades()->orderBy('id')->pluck('symbol')->all())->toBe($rankExit ? ['A', 'A', 'B'] : ['A']);
    if ($rankExit) {
        $sale = $backtest->trades()->where('trade_type', 'sell')->sole();
        expect($sale->reason)->toBe('Rank exceeded threshold (3 > 2)')
            ->and($sale->date->toDateString())->toBe($nextDay ? '2024-01-23' : '2024-01-22');
    }
})->with([true, false])->with([true, false]);

it('blocks additions to retained stocks failing the entry condition even when cash is available', function (string $weightage) {
    $backtest = scopedBacktest(['weightage' => $weightage, 'max_stocks_to_hold' => 2]);
    foreach (['2024-01-08', '2024-01-15'] as $date) {
        $later = $date === '2024-01-15';
        createScreenResultRow('A', 'A', $date, ['beta' => $later ? 2 : 1, 'close_adjusted' => $later ? 10 : 100]);
        createScreenResultRow('B', 'B', $date, ['absolute_return_one_year' => $later ? -10 : 20]);
        createScreenResultRow('C', 'C', $date, ['sharpe_return_one_year' => 2, 'close_adjusted' => 4000]);
    }

    app(RunBacktestAction::class)->execute($backtest);

    expect($backtest->trades()->where('symbol', 'A')->count())->toBe(1)
        ->and($backtest->trades()->where('trade_type', 'sell')->where('symbol', 'B')->count())->toBe(1);
})->with(['equal_weight', 'equal_weight_rebalanced', 'rank_weighted', 'price_weighted', 'inverse_volatility']);

it('keeps spare cash when no purchases qualify under the selected entry or liquidity rule', function (bool $relative, string $weightage) {
    $backtest = scopedBacktest([
        'initial_capital' => 1099, 'weightage' => $weightage,
        'filter_scopes' => $relative ? null : ['ignore_above_beta' => 'entry'],
        'liquidity_top_percent' => $relative ? 50 : null,
        'liquidity_floor' => $relative ? 1000 : null,
    ]);
    createScreenResultRow('A', 'A', '2024-01-08');
    createScreenResultRow('A', 'A', '2024-01-15', [
        'close_adjusted' => 50, 'beta' => $relative ? 1 : 2, 'median_volume_one_year' => $relative ? 500 : 20000000,
    ]);
    app(RunBacktestAction::class)->execute($backtest);

    expect($backtest->trades()->sole()->quantity)->toBe(10)
        ->and((float) $backtest->dailySnapshots()->latest('date')->first()->cash)->toBe(99.0);
})->with([false, true])->with(['equal_weight', 'equal_weight_rebalanced']);

it('does not change the existing cash fallback when a scoped condition is switched off', function () {
    $backtest = scopedBacktest(['initial_capital' => 1099, 'filter_scopes' => ['ignore_above_beta' => 'off']]);
    createScreenResultRow('A', 'A', '2024-01-08', ['beta' => 2]);
    createScreenResultRow('A', 'A', '2024-01-15', ['close_adjusted' => 50, 'absolute_return_one_year' => -10, 'beta' => 2]);

    app(RunBacktestAction::class)->execute($backtest);

    expect($backtest->trades()->where('trade_type', 'buy')->orderBy('date')->pluck('quantity')->all())->toBe([10, 1]);
});

it('checks entry conditions on a forced replacement and a later re-entry', function () {
    $backtest = scopedBacktest([
        'apply_stop_loss' => true, 'stop_loss_proceeds' => 'replace_immediately', 'worst_rank_held' => 1,
    ]);
    foreach (['2024-01-08' => 100, '2024-01-09' => 89, '2024-01-10' => 88, '2024-01-15' => 90, '2024-01-22' => 110] as $date => $price) {
        createScreenResultRow('A', 'A', $date, [
            'close_adjusted' => $price, 'beta' => $date === '2024-01-15' ? 2 : 1,
        ]);
        createScreenResultRow('B', 'B', $date, ['sharpe_return_one_year' => 8, 'beta' => 2]);
        createScreenResultRow('C', 'C', $date, ['sharpe_return_one_year' => 6]);
    }
    app(RunBacktestAction::class)->execute($backtest);

    $buys = $backtest->trades()->where('trade_type', 'buy')->orderBy('date')->get();
    expect($buys->pluck('symbol')->all())->toBe(['A', 'C', 'A'])
        ->and($buys[1]->date->toDateString())->toBe('2024-01-10')
        ->and($buys[2]->date->toDateString())->toBe('2024-01-22');
});

it('buys without an exit-only condition and reports only the failed exit rule on the decision date', function () {
    $backtest = scopedBacktest([
        'execute_next_trading_day' => true, 'apply_ema' => true, 'above_ema_50' => true, 'above_ema_200' => true,
        'filter_scopes' => ['ignore_above_beta' => 'entry', 'above_ema_50' => 'entry', 'above_ema_200' => 'exit'],
    ]);
    foreach (['2024-01-08', '2024-01-09', '2024-01-15', '2024-01-16'] as $date) {
        $later = $date === '2024-01-15';
        createScreenResultRow('A', 'A', $date, [
            'beta' => $later ? 2 : 1, 'ema_50' => $later ? 110 : 90, 'ema_200' => $date === '2024-01-16' ? 90 : 105,
        ]);
        createScreenResultRow('B', 'B', $date, ['ema_50' => 80, 'ema_200' => 90, 'sharpe_return_one_year' => 1]);
    }
    app(RunBacktestAction::class)->execute($backtest);

    $sale = $backtest->trades()->where('trade_type', 'sell')->sole();
    expect($sale->symbol)->toBe('A')->and($sale->reason)->toContain('200-day EMA')->not->toContain('Beta', '50-day EMA')
        ->and($sale->date->toDateString())->toBe('2024-01-16')
        ->and($backtest->trades()->where('trade_type', 'buy')->orderBy('id')->pluck('symbol')->all())->toBe(['A', 'B']);
});

it('uses the selected scope for each enabled comparison before combined ranking', function (string $key, array $settings, array $quote) {
    $date = '2024-01-08';
    foreach (['HELD', 'NEW'] as $symbol) {
        createScreenResultRow($symbol, $symbol, $date, $quote);
    }
    $engine = app(ApplyBacktestFiltersAction::class);
    foreach (['both' => [], 'entry' => ['HELD'], 'exit' => ['NEW'], 'off' => ['HELD', 'NEW']] as $mode => $expected) {
        $backtest = Backtest::factory()->make([
            ...$settings, 'apply_factor_two' => true, 'filter_scopes' => $mode === 'both' ? null : [$key => $mode],
        ]);
        $result = $engine->forDecision($backtest, $date, ['HELD']);
        expect($result['stocks']->pluck('symbol')->all())->toBe($expected);
    }
})->with([
    ['ignore_above_beta', ['ignore_above_beta' => 1.25], ['beta' => null]],
    ['minimum_return_one_year', ['minimum_return_one_year' => 10], ['absolute_return_one_year' => 10]],
    ['above_ma_20', ['apply_ma' => true, 'above_ma_20' => true], ['ma_20' => 100]],
    ['below_ema_50', ['apply_ema' => true, 'below_ema_50' => true], ['ema_50' => 90]],
    ['away_from_high_one_year', ['away_from_high_one_year' => 5], ['away_from_high_one_year' => -5]],
    ['away_from_high_all_time', ['away_from_high_all_time' => 10], ['away_from_high_all_time' => -10]],
    ['positive_days_percent_three_months', ['positive_days_percent_three_months' => 56], []],
]);
