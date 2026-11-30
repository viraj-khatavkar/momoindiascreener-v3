<?php

use App\Actions\Backtest\ApplyBacktestFiltersAction;
use App\Actions\Backtest\CalculateBacktestMetricsAction;
use App\Actions\Backtest\RunBacktestAction;
use App\Enums\BacktestWeightageEnum;
use App\Enums\CorporateActionTypeEnum;
use App\Models\Backtest;
use App\Models\BacktestNseInstrumentPrice;
use App\Models\NseIndex;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    $this->previousMissingAttributeCheck = Model::preventsAccessingMissingAttributes();
    Model::preventAccessingMissingAttributes();
});

afterEach(function () {
    Model::preventAccessingMissingAttributes($this->previousMissingAttributeCheck);
});

// ==========================================================================
// HELPERS
// ==========================================================================

function seedInstrument(string $date, string $symbol, float $adjustedPrice, array $overrides = []): void
{
    $defaults = [
        'date' => $date, 'symbol' => $symbol, 'name' => $symbol, 'series' => 'EQ',
        'is_delisted' => false,
        'open_adjusted' => $adjustedPrice, 'high_adjusted' => $adjustedPrice,
        'low_adjusted' => $adjustedPrice, 'close_adjusted' => $adjustedPrice,
        'open_raw' => $adjustedPrice * 10, 'high_raw' => $adjustedPrice * 10,
        'low_raw' => $adjustedPrice * 10, 'close_raw' => $adjustedPrice * 10,
        'volume_adjusted' => 1000000, 'volume_shares_adjusted' => 100000,
        'volume_raw' => 1000000, 'volume_shares_raw' => 100000,
        't_percent' => 1, 't_percent_raw' => 1, 'marketcap' => 500000, 'price_to_earnings' => 20,
        'variance_one_year' => 0.01, 'variance_nine_months' => 0.01, 'variance_six_months' => 0.01,
        'variance_three_months' => 0.01, 'variance_one_months' => 0.01,
        'standard_deviation_one_year' => 0.1, 'standard_deviation_nine_months' => 0.1,
        'standard_deviation_six_months' => 0.1, 'standard_deviation_three_months' => 0.1, 'standard_deviation_one_months' => 0.1,
        'volatility_one_year' => 0.35, 'volatility_nine_months' => 0.3, 'volatility_six_months' => 0.3,
        'volatility_three_months' => 0.3, 'volatility_one_months' => 0.3,
        'covariance' => 0.01, 'beta' => 1.0,
        'absolute_return_one_year' => 20, 'absolute_return_nine_months' => 15, 'absolute_return_six_months' => 10,
        'absolute_return_three_months' => 5, 'absolute_return_one_months' => 2,
        'average_absolute_return_twelve_nine_six_three_one_months' => 10, 'average_absolute_return_twelve_nine_six_three_months' => 12,
        'average_absolute_return_twelve_nine_six_months' => 15, 'average_absolute_return_twelve_nine_months' => 17,
        'average_absolute_return_twelve_six_three_one_months' => 9, 'average_absolute_return_twelve_six_three_months' => 11,
        'average_absolute_return_twelve_six_months' => 15, 'average_absolute_return_twelve_three_one_months' => 9,
        'average_absolute_return_twelve_three_months' => 12, 'average_absolute_return_twelve_nine_three_one_months' => 10,
        'average_absolute_return_twelve_nine_three_months' => 13, 'average_absolute_return_nine_six_three_one_months' => 8,
        'average_absolute_return_nine_six_three_months' => 10, 'average_absolute_return_nine_six_months' => 12,
        'average_absolute_return_six_three_one_months' => 5, 'average_absolute_return_six_three_months' => 7,
        'average_absolute_return_three_one_months' => 3,
        'sharpe_return_one_year' => 2.0, 'sharpe_return_nine_months' => 1.8, 'sharpe_return_six_months' => 1.5,
        'sharpe_return_three_months' => 1.0, 'sharpe_return_one_months' => 0.5,
        'average_sharpe_return_twelve_nine_six_three_one_months' => 1.3, 'average_sharpe_return_twelve_nine_six_three_months' => 1.5,
        'average_sharpe_return_twelve_nine_six_months' => 1.7, 'average_sharpe_return_twelve_nine_months' => 1.9,
        'average_sharpe_return_twelve_six_three_one_months' => 1.2, 'average_sharpe_return_twelve_six_three_months' => 1.4,
        'average_sharpe_return_twelve_six_months' => 1.6, 'average_sharpe_return_twelve_three_one_months' => 1.1,
        'average_sharpe_return_twelve_three_months' => 1.3, 'average_sharpe_return_twelve_nine_three_one_months' => 1.2,
        'average_sharpe_return_twelve_nine_three_months' => 1.5, 'average_sharpe_return_nine_six_three_one_months' => 1.0,
        'average_sharpe_return_nine_six_three_months' => 1.2, 'average_sharpe_return_nine_six_months' => 1.4,
        'average_sharpe_return_six_three_one_months' => 0.8, 'average_sharpe_return_six_three_months' => 1.0,
        'average_sharpe_return_three_one_months' => 0.5,
        'rsi_one_year' => 55, 'rsi_nine_months' => 55, 'rsi_six_months' => 55, 'rsi_three_months' => 55, 'rsi_one_months' => 55,
        'average_rsi_twelve_nine_six_three_one_months' => 55, 'average_rsi_twelve_nine_six_three_months' => 55,
        'average_rsi_twelve_nine_six_months' => 55, 'average_rsi_twelve_nine_months' => 55,
        'average_rsi_twelve_six_three_one_months' => 55, 'average_rsi_twelve_six_three_months' => 55,
        'average_rsi_twelve_six_months' => 55, 'average_rsi_twelve_three_one_months' => 55,
        'average_rsi_twelve_three_months' => 55, 'average_rsi_twelve_nine_three_one_months' => 55,
        'average_rsi_twelve_nine_three_months' => 55, 'average_rsi_nine_six_three_one_months' => 55,
        'average_rsi_nine_six_three_months' => 55, 'average_rsi_nine_six_months' => 55,
        'average_rsi_six_three_one_months' => 55, 'average_rsi_six_three_months' => 55,
        'average_rsi_three_one_months' => 55,
        'absolute_divide_beta_return_one_year' => 20, 'sharpe_divide_beta_return_one_year' => 2,
        'average_sharpe_divide_beta_return_twelve_nine_six_three_months' => 1.5,
        'average_sharpe_divide_beta_return_twelve_six_three_months' => 1.3,
        'average_sharpe_divide_beta_return_twelve_six_months' => 1.5,
        'return_twelve_minus_one_months' => 18, 'return_twelve_minus_two_months' => 15,
        'circuits_one_year' => 0, 'circuits_nine_months' => 0, 'circuits_six_months' => 0,
        'circuits_three_months' => 0, 'circuits_one_months' => 0,
        'positive_days_percent_one_year' => 55, 'positive_days_percent_nine_months' => 55,
        'positive_days_percent_six_months' => 55, 'positive_days_percent_three_months' => 55,
        'positive_days_percent_one_months' => 55,
        'away_from_high_one_year' => -5, 'away_from_high_all_time' => -10,
        'high_one_year' => $adjustedPrice * 1.1, 'high_all_time' => $adjustedPrice * 1.2,
        'ma_200' => $adjustedPrice * 0.9, 'ma_100' => $adjustedPrice * 0.95,
        'ma_50' => $adjustedPrice * 0.98, 'ma_20' => $adjustedPrice * 0.99,
        'ema_200' => $adjustedPrice * 0.9, 'ema_100' => $adjustedPrice * 0.95,
        'ema_50' => $adjustedPrice * 0.98, 'ema_20' => $adjustedPrice * 0.99,
        'median_volume_one_year' => 50000000,
        'volume_day' => 1000000, 'volume_one_year_average' => 1000000,
        'volume_nine_months_average' => 1000000, 'volume_six_months_average' => 1000000,
        'volume_three_months_average' => 1000000, 'volume_one_months_average' => 1000000,
        'volume_week_average' => 1000000,
        'is_nifty_50' => true, 'is_nifty_next_50' => false, 'is_nifty_100' => true,
        'is_nifty_200' => true, 'is_nifty_midcap_100' => false, 'is_nifty_500' => true,
        'is_nifty_smallcap_250' => false, 'is_nifty_allcap' => true, 'is_etf' => false,
    ];

    BacktestNseInstrumentPrice::insert(array_merge($defaults, $overrides));
}

function seedIndexRange(string $from, string $to, float $close): void
{
    $d = new DateTime($from);
    $end = new DateTime($to);
    while ($d <= $end) {
        if ((int) $d->format('N') <= 5) {
            NseIndex::insert([
                'symbol' => 'Nifty 50', 'slug' => 'nifty-50', 'date' => $d->format('Y-m-d'),
                'open' => $close, 'high' => $close, 'low' => $close, 'close' => $close,
                'points_change' => 0, 'percentage_change' => 0, 'volume' => 0, 'turnover' => 0,
                'price_to_earnings' => 20, 'price_to_book' => 3, 'dividend_yield' => 1.5,
            ]);
        }
        $d->modify('+1 day');
    }
}

function tradingDates(int $count = 30): array
{
    $dates = [];
    $d = new DateTime('2011-01-05');
    while (count($dates) < $count) {
        if ((int) $d->format('N') <= 5) {
            $dates[] = $d->format('Y-m-d');
        }
        $d->modify('+1 day');
    }

    return $dates;
}

function makeBacktest(User $user, array $overrides = []): Backtest
{
    return Backtest::factory()->create(array_merge([
        'user_id' => $user->id, 'max_stocks_to_hold' => 3, 'worst_rank_held' => 5,
        'rebalance_frequency' => 'weekly', 'rebalance_day' => 1,
        'weightage' => 'equal_weight', 'cash_call' => 'no_cash_call',
        'cash_call_index' => 'nifty-50', 'cash_call_dma_period' => 20,
        'cash_return_rate' => 0, 'initial_capital' => 1000000,
        'median_volume_one_year' => 10000000, 'minimum_return_one_year' => -100,
        'execute_next_trading_day' => false, 'apply_hold_above_dma' => false,
    ], $overrides));
}

function run(Backtest $bt): void
{
    $action = app(RunBacktestAction::class);
    $action->execute($bt);
    app(CalculateBacktestMetricsAction::class)->execute($bt);
}

// ==========================================================================
// MONEY CONSERVATION
// ==========================================================================

it('reconciles position results with the trade log and final value for each weighting method', function (BacktestWeightageEnum $weightage, bool $nextDay) {
    $dates = tradingDates(20);
    foreach ($dates as $index => $date) {
        seedInstrument($date, 'A', 100 + 5 * $index, [
            'sharpe_return_one_year' => $index < 8 || $index >= 13 ? 5 : 0.1,
            'volatility_one_year' => 0.2 + $index / 100,
        ]);
        seedInstrument($date, 'B', 200 - 3 * $index, ['sharpe_return_one_year' => 4, 'volatility_one_year' => 0.4]);
        seedInstrument($date, 'C', 150 + $index, ['sharpe_return_one_year' => 3, 'volatility_one_year' => 0.3]);
    }
    $backtest = makeBacktest(User::factory()->create(['is_paid' => true]), [
        'weightage' => $weightage, 'max_stocks_to_hold' => 2, 'worst_rank_held' => 2,
        'execute_next_trading_day' => $nextDay, 'brokerage_rate' => 0.1,
    ]);

    run($backtest);

    $metrics = $backtest->summaryMetrics;
    $performance = $metrics->stock_performance;
    $open = collect($performance['open_positions']);
    $lastSnapshot = $backtest->dailySnapshots()->orderByDesc('date')->first();
    $realized = (float) $backtest->trades()->where('trade_type', 'sell')->sum('realized_pnl');

    expect($performance['closed']['count'])->toBeGreaterThan(0)
        ->and($performance['closed']['net_pnl'] + $open->sum('net_pnl'))
        ->toEqualWithDelta((float) $metrics->final_value - (float) $backtest->initial_capital, 0.05)
        ->and($performance['closed']['net_pnl'] + $open->sum('realized_pnl'))->toEqualWithDelta($realized, 0.05)
        ->and($open->sum('unrealized_value'))->toEqualWithDelta((float) $lastSnapshot->portfolio_value, 0.01)
        ->and($performance['closed']['count'])->toBe($performance['closed']['winners'] + $performance['closed']['losers'] + $performance['closed']['breakeven']);
})->with(BacktestWeightageEnum::cases())->with([false, true]);

it('conserves money on day one: total value plus charges equals initial capital', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100 + $i, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200 + $i, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 300 + $i, ['sharpe_return_one_year' => 3.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user);
    run($bt);

    $snap = $bt->dailySnapshots()->orderBy('date')->first();
    $charges = (float) $bt->trades()->where('date', $dates[0])->sum('total_charges');
    expect(round((float) $snap->total_value + $charges, 2))->toBe(1000000.00);
});

it('conserves money across rebalances with flat prices: total value plus charges equals initial capital', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // FLAT prices: no market gains, only transaction costs reduce value
    // A sharpe drops → sold and replaced → generates charges but no market PnL
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => $i < 8 ? 5.0 : 0.1]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 3.5]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['worst_rank_held' => 3]);
    run($bt);

    $sells = $bt->trades()->where('trade_type', 'sell')->count();
    expect($sells)->toBeGreaterThan(0, 'Expected sells to occur');

    // With flat prices: total_value + all charges = initial capital (no market gains/losses)
    $allCharges = (float) $bt->trades()->sum('total_charges');
    $lastSnap = $bt->dailySnapshots()->orderBy('date', 'desc')->first();
    expect(round((float) $lastSnap->total_value + $allCharges, 0))->toBe(1000000.0);
});

it('records the simulated period on the summary metrics', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);
    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['max_stocks_to_hold' => 2]);
    run($bt);

    $metrics = $bt->summaryMetrics;
    expect($metrics->start_date->format('Y-m-d'))->toBe($dates[0])
        ->and($metrics->end_date->format('Y-m-d'))->toBe(end($dates));
});

it('reports simulation progress for fewer than fifty trading days', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $backtest = makeBacktest($user, ['max_stocks_to_hold' => 1]);
    $action = app(RunBacktestAction::class);

    $action->execute($backtest);

    expect($backtest->refresh()->progress)->toBe(95);
});

// ==========================================================================
// SELL PRICE CORRECTNESS
// ==========================================================================

it('sells at the current days price not the previous days', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A: price rises 2/day, sharpe drops at day 8 → will be sold
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100 + $i * 2, ['sharpe_return_one_year' => $i < 8 ? 5.0 : 0.1]);
        seedInstrument($date, 'B', 200 + $i, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150 + $i, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250 + $i, ['sharpe_return_one_year' => 3.5]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['worst_rank_held' => 3]);
    run($bt);

    $aSells = $bt->trades()->where('trade_type', 'sell')->where('symbol', 'A')->get();
    expect($aSells)->not->toBeEmpty();

    foreach ($aSells as $trade) {
        $today = BacktestNseInstrumentPrice::where('symbol', 'A')->where('date', $trade->date)->first();
        $yesterday = BacktestNseInstrumentPrice::where('symbol', 'A')->where('date', '<', $trade->date)->orderBy('date', 'desc')->first();

        expect(round((float) $trade->price, 2))->toBe(round((float) $today->close_adjusted, 2));
        if ($yesterday) {
            expect((float) $trade->price)->not->toBe((float) $yesterday->close_adjusted, 'Sell should NOT be at yesterdays price');
        }
    }
});

it('records realized pnl against cost basis on every sell trade', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A: rises 2/day, sharpe drops at day 8 → sold at a profit
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100 + $i * 2, ['sharpe_return_one_year' => $i < 8 ? 5.0 : 0.1]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 3.5]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['worst_rank_held' => 3]);
    run($bt);

    $aBuy = $bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->first();
    $aSell = $bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->first();

    expect($aSell)->not->toBeNull();

    // Cost basis is charge-inclusive: the buy's net_amount (gross + charges).
    $costBasis = (float) $aBuy->net_amount / $aBuy->quantity * $aSell->quantity;
    $expectedPnl = round((float) $aSell->net_amount - $costBasis, 2);

    expect(round((float) $aSell->realized_pnl, 2))->toBe($expectedPnl)
        ->and((float) $aSell->realized_pnl)->toBeGreaterThan(0)
        ->and(round((float) $aSell->realized_pnl_pct, 2))->toBe(round($expectedPnl / $costBasis * 100, 2))
        ->and($aBuy->realized_pnl)->toBeNull();
});

it('nets buy-side charges out of realized pnl on a flat-price round trip', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A: flat price, sharpe drops at day 8 → sold at exactly its buy price,
    // so the only realized P&L is the full round-trip charges.
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => $i < 8 ? 5.0 : 0.1]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 3.5]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['worst_rank_held' => 3, 'brokerage_rate' => 0.5]);
    run($bt);

    $aSell = $bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->first();
    $aBuys = $bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->where('date', '<', $aSell->date)->get();

    expect($aSell)->not->toBeNull()
        ->and(round((float) $aSell->realized_pnl, 2))
        ->toBe(round((float) $aSell->net_amount - (float) $aBuys->sum('net_amount'), 2))
        // The loss must exceed the buy-side charges alone — proof they are
        // part of the basis and not just the sell-side charges.
        ->and((float) $aSell->realized_pnl)->toBeLessThan(-(float) $aBuys->sum('total_charges'));

    // The trade log and the position metrics agree on this closed cycle —
    // same net P&L and the same charge-inclusive percentage.
    $aPosition = collect($bt->summaryMetrics->stock_performance['top_losers']['net_pnl'])->firstWhere('symbol', 'A');

    expect($aPosition)->not->toBeNull()
        ->and((float) $aPosition['net_pnl'])->toEqualWithDelta((float) $aSell->realized_pnl, 0.01)
        ->and((float) $aPosition['pnl_pct'])->toEqualWithDelta((float) $aSell->realized_pnl_pct, 0.01);
});

// ==========================================================================
// FULL CASH CALL BELOW DMA
// ==========================================================================

it('sells everything when index drops below its dma', function () {
    $dates = tradingDates(20);

    // Index: 6000 for 200 days before backtest, then crashes to 3000 at day 8
    seedIndexRange('2010-01-01', $dates[7], 6000);
    seedIndexRange($dates[8], end($dates), 3000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 300, ['sharpe_return_one_year' => 3.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['cash_call' => 'full_cash_below_index_dma', 'cash_call_dma_period' => 20]);
    run($bt);

    $lastSnap = $bt->dailySnapshots()->orderBy('date', 'desc')->first();
    expect($lastSnap->holdings_count)->toBe(0);

    $cashCallSells = $bt->trades()->where('reason', 'like', '%Cash call%')->count();
    expect($cashCallSells)->toBeGreaterThan(0);
});

// ==========================================================================
// GOLD ALLOCATION
// ==========================================================================

it('rotates to goldbees when index drops below dma', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', $dates[7], 6000);
    seedIndexRange($dates[8], end($dates), 3000);

    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 300, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'GOLDBEES', 2500, ['sharpe_return_one_year' => 0.1, 'is_etf' => true]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['cash_call' => 'allocate_to_gold_below_index_dma', 'cash_call_dma_period' => 20]);
    run($bt);

    $goldBuys = $bt->trades()->where('trade_type', 'buy')->where('symbol', 'GOLDBEES')->count();
    expect($goldBuys)->toBeGreaterThan(0);

    $lastSnap = $bt->dailySnapshots()->orderBy('date', 'desc')->first();
    expect($lastSnap->holdings_count)->toBe(1);
});

// ==========================================================================
// HOLD ABOVE DMA OVERRIDE
// ==========================================================================

it('keeps moving average filters unchanged after a later corporate action', function (string $average, int $period, string $direction) {
    $column = $average.'_'.$period;
    $date = '2011-01-05';

    foreach (['BELOW' => 90, 'EQUAL' => 100, 'ABOVE' => 110] as $symbol => $price) {
        seedInstrument($date, $symbol, $price, ['close_raw' => $price, $column => 100]);
        createCorporateAction($symbol, '2011-01-06', ['price_adjustment_factor' => 2]);
    }

    $backtest = makeBacktest(User::factory()->create(), [
        'apply_'.$average => true,
        $direction.'_'.$column => true,
    ]);
    $filters = app(ApplyBacktestFiltersAction::class);
    $expectedSymbols = [strtoupper($direction)];

    expect($filters->execute($backtest, $date)->pluck('symbol')->all())->toBe($expectedSymbols);

    $this->artisan('backtest:adjust-corporate-action', ['--date' => '2011-01-06'])
        ->assertSuccessful();

    expect($filters->execute($backtest, $date)->pluck('symbol')->all())->toBe($expectedSymbols);
})->with(['ma', 'ema'])->with([20, 50, 100, 200])->with(['above', 'below']);

it('keeps past drawdown unchanged when later data adjusts prices used by the hold above dma rule', function (int $period) {
    $dates = tradingDates(10);
    $column = 'ma_'.$period;

    foreach ($dates as $index => $date) {
        $price = $index < 5 ? 100 : ($index < 9 ? 70 : 30);
        seedInstrument($date, 'A', $price, [
            'close_raw' => $price,
            'sharpe_return_one_year' => $index < 5 ? 5 : 1,
            $column => $price * 1.1,
        ]);
        seedInstrument($date, 'B', 100, ['sharpe_return_one_year' => 4]);
    }

    $settings = [
        'max_stocks_to_hold' => 1,
        'worst_rank_held' => 1,
        'apply_hold_above_dma' => true,
        'hold_above_dma_period' => $period,
        'brokerage_rate' => 0,
        'stt_rate' => 0,
        'transaction_charges_rate' => 0,
        'sebi_charges_rate' => 0,
        'stamp_charges_rate' => 0,
    ];
    $user = User::factory()->create();
    $original = makeBacktest($user, $settings);
    run($original);

    expect((float) $original->summaryMetrics->max_drawdown)->toBe(-0.3)
        ->and($original->trades()->where('symbol', 'A')->where('trade_type', 'sell')->count())->toBe(1);

    createCorporateAction('A', '2011-01-19', ['price_adjustment_factor' => 2]);
    $this->artisan('backtest:adjust-corporate-action', ['--date' => '2011-01-19'])
        ->assertSuccessful();
    seedInstrument('2011-01-19', 'A', 15, [
        'close_raw' => 15, 'sharpe_return_one_year' => 1, $column => 16.5,
    ]);
    seedInstrument('2011-01-19', 'B', 100, ['sharpe_return_one_year' => 4]);

    $extended = makeBacktest($user, $settings);
    run($extended);

    expect($extended->dailySnapshots()->where('date', '<=', end($dates))->orderBy('date')->pluck('nav')->all())
        ->toBe($original->dailySnapshots()->orderBy('date')->pluck('nav')->all())
        ->and($extended->summaryMetrics->max_drawdown)->toBe($original->summaryMetrics->max_drawdown)
        ->and($extended->summaryMetrics->max_drawdown_start_date->toDateString())
        ->toBe($original->summaryMetrics->max_drawdown_start_date->toDateString())
        ->and($extended->summaryMetrics->max_drawdown_end_date->toDateString())
        ->toBe($original->summaryMetrics->max_drawdown_end_date->toDateString());
})->with([20, 50, 100, 200]);

it('reports a moving average exit using adjusted prices', function (string $average, string $label) {
    foreach (tradingDates(10) as $index => $date) {
        seedInstrument($date, 'A', $index < 5 ? 110 : 90, [
            $average.'_200' => 100, 'sharpe_return_one_year' => 5,
        ]);
        seedInstrument($date, 'B', 110, [$average.'_200' => 100, 'sharpe_return_one_year' => 4]);
    }

    $backtest = makeBacktest(User::factory()->create(), [
        'max_stocks_to_hold' => 1,
        'apply_'.$average => true,
        'above_'.$average.'_200' => true,
    ]);
    run($backtest);

    $sell = $backtest->trades()->where('symbol', 'A')->where('trade_type', 'sell')->first();

    expect($sell)->not->toBeNull()
        ->and($sell->reason)->toBe('Below 200-day '.$label);
})->with(['simple average' => ['ma', 'MA'], 'exponential average' => ['ema', 'EMA']]);

it('protects a stock from selling when it is above its own dma', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A: sharpe drops at day 8 but price stays ABOVE ma_200 → protected
    foreach ($dates as $i => $date) {
        $aPrice = 100 + $i;
        seedInstrument($date, 'A', $aPrice, [
            'sharpe_return_one_year' => $i < 8 ? 5.0 : 0.1,
            'ma_200' => $aPrice * 0.5, // price well above MA → protected
        ]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 300, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 400, ['sharpe_return_one_year' => 3.5]);
    }

    $user = User::factory()->create(['is_paid' => true]);

    $btNoHold = makeBacktest($user, ['worst_rank_held' => 3, 'apply_hold_above_dma' => false]);
    run($btNoHold);
    $aSellsNoHold = $btNoHold->trades()->where('trade_type', 'sell')->where('symbol', 'A')->count();

    $btWithHold = makeBacktest($user, ['worst_rank_held' => 3, 'apply_hold_above_dma' => true, 'hold_above_dma_period' => 200]);
    run($btWithHold);
    $aSellsWithHold = $btWithHold->trades()->where('trade_type', 'sell')->where('symbol', 'A')->count();

    expect($aSellsNoHold)->toBeGreaterThan(0, 'Without override, A should be sold')
        ->and($aSellsWithHold)->toBe(0, 'With override, A should be protected (above 200 DMA)');
});

// ==========================================================================
// EXECUTE NEXT TRADING DAY
// ==========================================================================

it('uses the decision day for the hold above dma rule and the execution day for the sale', function (int $period, bool $executeNextDay, float $decisionPrice, float $executionPrice, bool $shouldSell) {
    $dates = tradingDates(8);

    foreach ($dates as $index => $date) {
        $price = match ($index) {
            6 => $decisionPrice,
            7 => $executionPrice,
            default => 110,
        };
        seedInstrument($date, 'A', $price, [
            'ma_'.$period => 100,
            'sharpe_return_one_year' => $index < 6 ? 5 : 1,
        ]);
        seedInstrument($date, 'B', 100, ['sharpe_return_one_year' => 4]);
    }

    $backtest = makeBacktest(User::factory()->create(), [
        'max_stocks_to_hold' => 1,
        'worst_rank_held' => 1,
        'rebalance_day' => 4,
        'apply_hold_above_dma' => true,
        'hold_above_dma_period' => $period,
        'execute_next_trading_day' => $executeNextDay,
    ]);
    run($backtest);

    $sales = $backtest->trades()->where('symbol', 'A')->where('trade_type', 'sell')->get();

    expect($sales)->toHaveCount($shouldSell ? 1 : 0);

    if ($shouldSell) {
        expect($sales->first()->date->toDateString())->toBe($dates[$executeNextDay ? 7 : 6])
            ->and((float) $sales->first()->price)->toBe($executeNextDay ? $executionPrice : $decisionPrice);
    }
})->with([20, 50, 100, 200])->with([false, true])->with([
    'above only on decision day' => [110.0, 90.0, false],
    'above only on execution day' => [90.0, 110.0, true],
]);

it('buys at next days price when execute next trading day is enabled', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A: 100 on day 1, 200 on day 2+ — clear price difference
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', $i === 0 ? 100 : 200, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 300, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 400, ['sharpe_return_one_year' => 3.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);

    $sameDay = makeBacktest($user, ['execute_next_trading_day' => false]);
    run($sameDay);

    $nextDay = makeBacktest($user, ['execute_next_trading_day' => true]);
    run($nextDay);

    $sameDayBuy = $sameDay->trades()->where('symbol', 'A')->where('trade_type', 'buy')->first();
    $nextDayBuy = $nextDay->trades()->where('symbol', 'A')->where('trade_type', 'buy')->first();

    // Same day: bought at 100 (day 1), next day: bought at 200 (day 2)
    expect(round((float) $sameDayBuy->price, 2))->toBe(100.00)
        ->and(round((float) $nextDayBuy->price, 2))->toBe(200.00)
        ->and($nextDayBuy->date->format('Y-m-d'))->toBe($dates[1]);
});

it('uses the scheduled closing signals and measures drawdown from the holdings actually carried', function (
    int $weekday, bool $nextDay, array $expectedBuys, float $expectedDrawdown, string $expectedTrough,
) {
    foreach ([
        '2024-01-08' => [100, 50], '2024-01-09' => [100, 50], '2024-01-10' => [100, 50],
        '2024-01-11' => [100, 50], '2024-01-12' => [80, 50],
        '2024-01-15' => [100, 45], '2024-01-16' => [100, 50], '2024-01-17' => [100, 50],
        '2024-01-18' => [100, 50], '2024-01-19' => [80, 50], '2024-01-22' => [100, 50],
    ] as $date => [$closeA, $closeB]) {
        // B outranks A on the first Thursday. A regains first place on Friday.
        seedInstrument($date, 'A', $closeA, ['sharpe_return_one_year' => $date === '2024-01-11' ? 1 : 3]);
        seedInstrument($date, 'B', $closeB, ['sharpe_return_one_year' => 2]);
    }
    $backtest = makeBacktest(User::factory()->create(), [
        'start_date' => '2024-01-08', 'initial_capital' => 10000,
        'max_stocks_to_hold' => 1, 'worst_rank_held' => 1,
        'rebalance_day' => $weekday, 'execute_next_trading_day' => $nextDay, 'skip_circuit_trades' => false,
        'brokerage_rate' => 0, 'stt_rate' => 0, 'transaction_charges_rate' => 0,
        'sebi_charges_rate' => 0, 'gst_rate' => 0, 'stamp_charges_rate' => 0,
    ]);

    run($backtest);

    $buys = $backtest->trades()->where('trade_type', 'buy')->orderBy('date')->get()
        ->map(fn ($trade) => [$trade->date->toDateString(), $trade->symbol, (float) $trade->price, $trade->quantity])->all();
    $metrics = $backtest->summaryMetrics;
    expect($buys)->toEqual($expectedBuys)
        ->and((float) $metrics->final_value)->toBe(10000.0)
        ->and((float) $metrics->cagr)->toBe(0.0)
        ->and((float) $metrics->max_drawdown)->toBe($expectedDrawdown)
        ->and($metrics->max_drawdown_end_date->toDateString())->toBe($expectedTrough)
        ->and((float) $backtest->dailySnapshots()->where('date', $expectedTrough)->value('nav'))->toEqual(100 * (1 + $expectedDrawdown));
})->with([
    'Thursday signal and Thursday close' => [4, false, [
        ['2024-01-08', 'A', 100, 100], ['2024-01-11', 'B', 50, 200], ['2024-01-18', 'A', 100, 100],
    ], -0.20, '2024-01-19'],
    'Thursday signal and Friday close' => [4, true, [
        ['2024-01-09', 'A', 100, 100], ['2024-01-12', 'B', 50, 160], ['2024-01-19', 'A', 80, 100],
    ], -0.28, '2024-01-15'],
    'Friday signal and Friday close' => [5, false, [
        ['2024-01-08', 'A', 100, 100],
    ], -0.20, '2024-01-12'],
]);

// ==========================================================================
// DEMERGER EXITS
// ==========================================================================

it('exits a held demerger stock one trading day before ex-date outside scheduled rebalance and buys a replacement', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    createCorporateAction('A', $dates[5], [
        'type' => CorporateActionTypeEnum::DEMERGER,
        'description' => 'Corporate Action: EQ A DEMERGER',
        'ratio' => 'DEMERGER',
    ]);

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user);
    run($bt);

    $aSell = $bt->trades()
        ->where('symbol', 'A')
        ->where('trade_type', 'sell')
        ->where('date', $dates[4])
        ->first();

    $dBuy = $bt->trades()
        ->where('symbol', 'D')
        ->where('trade_type', 'buy')
        ->where('date', $dates[4])
        ->first();

    expect($aSell)->not->toBeNull()
        ->and($aSell->reason)->toContain('Demerger ex-date on '.$dates[5])
        ->and($dBuy)->not->toBeNull()
        ->and($dBuy->reason)->toBe('Replacement after demerger exit');
});

it('gives the demerger exit priority over stale and current circuit restrictions', function (int $circuitDay, float $circuitPercent, bool $nextDay) {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $date) {
        $aTPercent = $date === $dates[$circuitDay] ? $circuitPercent : 1.0;
        $aPrice = $date === $dates[$circuitDay] ? 100 * (1 + $circuitPercent / 100) : 100;
        seedInstrument($date, 'A', $aPrice, ['sharpe_return_one_year' => 5.0, 't_percent' => $aTPercent]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    createCorporateAction('A', $dates[5], [
        'type' => CorporateActionTypeEnum::DEMERGER,
        'description' => 'Corporate Action: EQ A DEMERGER',
        'ratio' => 'DEMERGER',
    ]);

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['skip_circuit_trades' => true, 'exit_before_demerger' => true, 'execute_next_trading_day' => $nextDay]);
    run($bt);

    $sale = $bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->where('date', $dates[4])->sole();

    expect((float) $sale->price)->toBe($circuitDay === 4 ? 100 * (1 + $circuitPercent / 100) : 100.0)
        ->and($sale->reason)->toContain('Demerger ex-date on '.$dates[5])
        ->and($bt->trades()->where('symbol', 'D')->where('trade_type', 'buy')->where('date', $dates[4])->count())->toBe(1);
})->with([
    'earlier circuit' => [3, 5.0],
    'exit-day upper circuit' => [4, 5.0],
    'exit-day lower circuit' => [4, -5.0],
])->with([false, true]);

it('holds through a demerger when exit before demerger is disabled', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    createCorporateAction('A', $dates[5], [
        'type' => CorporateActionTypeEnum::DEMERGER,
        'description' => 'Corporate Action: EQ A DEMERGER',
        'ratio' => 'DEMERGER',
    ]);

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['exit_before_demerger' => false]);
    run($bt);

    expect($bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->count())->toBe(0)
        ->and($bt->trades()->where('symbol', 'D')->count())->toBe(0);
});

it('does not exit a demerger stock that is not held before the ex-date', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    createCorporateAction('D', $dates[5], [
        'type' => CorporateActionTypeEnum::DEMERGER,
        'description' => 'Corporate Action: EQ D DEMERGER',
        'ratio' => 'DEMERGER',
    ]);

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user);
    run($bt);

    expect($bt->trades()->where('date', $dates[4])->count())->toBe(0)
        ->and($bt->trades()->where('symbol', 'D')->count())->toBe(0);
});

it('blocks same-day re-entry when a demerger exit happens on a rebalance day', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    createCorporateAction('A', $dates[4], [
        'type' => CorporateActionTypeEnum::DEMERGER,
        'description' => 'Corporate Action: EQ A DEMERGER',
        'ratio' => 'DEMERGER',
    ]);

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user);
    run($bt);

    $dayBeforeExDateBuys = $bt->trades()
        ->where('date', $dates[3])
        ->where('trade_type', 'buy')
        ->pluck('symbol')
        ->all();

    expect($bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->where('date', $dates[3])->count())->toBe(1)
        ->and($bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->count())->toBe(1)
        ->and($dayBeforeExDateBuys)->toContain('D')
        ->and($dayBeforeExDateBuys)->not->toContain('A');
});

it('lets a same-day cash call rebalance consume demerger exit proceeds without buying a replacement first', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', $dates[7], 6000);
    seedIndexRange($dates[8], end($dates), 3000);

    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    createCorporateAction('A', $dates[9], [
        'type' => CorporateActionTypeEnum::DEMERGER,
        'description' => 'Corporate Action: EQ A DEMERGER',
        'ratio' => 'DEMERGER',
    ]);

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['cash_call' => 'full_cash_below_index_dma', 'cash_call_dma_period' => 20]);
    run($bt);

    $day8Trades = $bt->trades()->where('date', $dates[8])->get();

    expect($day8Trades->where('symbol', 'A')->where('trade_type', 'sell')->count())->toBe(1)
        ->and($day8Trades->where('symbol', 'D')->count())->toBe(0)
        ->and($bt->dailySnapshots()->where('date', $dates[8])->first()->holdings_count)->toBe(0);
});

// ==========================================================================
// BE SERIES EXITS
// ==========================================================================
// Rebalance day indices for tradingDates() with weekly/Mon: 0, 3, 8, 13, 18.

it('exits a held stock the day it moves to the BE series and buys a replacement', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A: top-ranked, moves from EQ to BE on day 4 (not a rebalance day).
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'series' => $i < 4 ? 'EQ' : 'BE']);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['exit_on_be_series' => true]);
    run($bt);

    $aSell = $bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->first();
    $dBuy = $bt->trades()->where('symbol', 'D')->where('trade_type', 'buy')->where('date', $dates[4])->first();

    expect($aSell)->not->toBeNull()
        ->and($aSell->date->format('Y-m-d'))->toBe($dates[4])
        ->and($aSell->reason)->toBe('Series changed to BE - exiting')
        ->and($dBuy)->not->toBeNull()
        ->and($dBuy->reason)->toBe('Replacement after BE series exit')
        // A stays rank 1 afterwards but is blocked from re-entry while in BE
        ->and($bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->count())->toBe(1);
});

it('keeps a held stock that moves to BE when exit on BE series is disabled', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'series' => $i < 4 ? 'EQ' : 'BE']);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user);
    run($bt);

    // series_be defaults to true, so A stays in the universe and is never sold
    expect($bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->count())->toBe(0)
        ->and($bt->trades()->where('symbol', 'D')->count())->toBe(0);
});

it('skips buying a BE series stock on entry when exit on BE series is enabled', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A: top-ranked but BE from day one; D should fill the third slot instead.
    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'series' => 'BE']);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['exit_on_be_series' => true]);
    run($bt);

    $day0Buys = $bt->trades()->where('date', $dates[0])->where('trade_type', 'buy')->pluck('symbol')->all();
    expect($day0Buys)->not->toContain('A')
        ->and($day0Buys)->toContain('B')
        ->and($day0Buys)->toContain('C')
        ->and($day0Buys)->toContain('D');
});

it('defers the BE series exit while the stock is in circuit and sells the next trading day', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A moves to BE on day 4 but is also in circuit that day → exit retried on day 5.
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, [
            'sharpe_return_one_year' => 5.0,
            'series' => $i < 4 ? 'EQ' : 'BE',
            't_percent' => $i === 4 ? 5.00 : 1.0,
        ]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['exit_on_be_series' => true]);
    run($bt);

    $aSells = $bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->get();
    expect($aSells)->toHaveCount(1)
        ->and($aSells->first()->date->format('Y-m-d'))->toBe($dates[5]);
});

it('forces the BE series exit when the held stock is in a stale circuit set', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A hits a circuit on rebalance day 3 (entering the stale circuit set),
    // then moves to BE on day 4 with a normal close — the exit must still fire.
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, [
            'sharpe_return_one_year' => 5.0,
            'series' => $i < 4 ? 'EQ' : 'BE',
            't_percent' => $i === 3 ? 5.00 : 1.0,
        ]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['exit_on_be_series' => true]);
    run($bt);

    expect($bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->where('date', $dates[4])->count())->toBe(1);
});

it('skips a BE series stock when choosing replacements for a BE exit', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A exits on day 4 (moves to BE). E — never held, top-ranked, but BE all
    // along — must be passed over for the replacement; EQ-series D gets it.
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'series' => $i < 4 ? 'EQ' : 'BE']);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
        seedInstrument($date, 'E', 300, ['sharpe_return_one_year' => 6.0, 'series' => 'BE']);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['exit_on_be_series' => true]);
    run($bt);

    $day4Buys = $bt->trades()->where('date', $dates[4])->where('trade_type', 'buy')->pluck('symbol')->all();
    expect($day4Buys)->toBe(['D'])
        ->and($bt->trades()->where('symbol', 'E')->count())->toBe(0);
});

it('does not re-buy a demerger-exited stock as a replacement for a same-day BE exit', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // Day 4 (non-rebalance): A exits ahead of its day-5 demerger ex-date and
    // B exits for moving to BE. A still ranks first — it must not come back
    // as B's replacement.
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0, 'series' => $i < 4 ? 'EQ' : 'BE']);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
        seedInstrument($date, 'E', 300, ['sharpe_return_one_year' => 1.5]);
    }

    createCorporateAction('A', $dates[5], [
        'type' => CorporateActionTypeEnum::DEMERGER,
        'description' => 'Corporate Action: EQ A DEMERGER',
        'ratio' => 'DEMERGER',
    ]);

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['exit_on_be_series' => true]);
    run($bt);

    $day4Trades = $bt->trades()->where('date', $dates[4])->get();

    expect($day4Trades->where('trade_type', 'sell')->pluck('symbol')->sort()->values()->all())->toBe(['A', 'B'])
        ->and($day4Trades->where('trade_type', 'buy')->pluck('symbol')->sort()->values()->all())->toBe(['D', 'E'])
        ->and($bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->count())->toBe(1);
});

it('blocks entry when the stock moves to BE on the execution day under execute next trading day', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // Decision day = day 0 (A still EQ); execution day = day 1 (A now BE).
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'series' => $i === 0 ? 'EQ' : 'BE']);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['exit_on_be_series' => true, 'execute_next_trading_day' => true]);
    run($bt);

    expect($bt->trades()->where('symbol', 'A')->count())->toBe(0);
});

it('lets the rebalance absorb a BE series exit on a rebalance day without re-buying it', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A moves to BE exactly on day 3, a rebalance day.
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'series' => $i < 3 ? 'EQ' : 'BE']);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['exit_on_be_series' => true]);
    run($bt);

    $day3Buys = $bt->trades()->where('date', $dates[3])->where('trade_type', 'buy')->get();

    expect($bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->where('date', $dates[3])->count())->toBe(1)
        ->and($day3Buys->pluck('symbol')->all())->toContain('D')
        ->and($day3Buys->pluck('symbol')->all())->not->toContain('A')
        // The scheduled rebalance absorbs the freed cash — no replacement flow
        ->and($day3Buys->firstWhere('symbol', 'D')->reason)->toBe('New entry');
});

// ==========================================================================
// EQUAL WEIGHT REBALANCED
// ==========================================================================

it('trims overweight positions when using equal weight rebalanced', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A: price doubles → becomes overweight → should be trimmed at rebalance
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100 + $i * 10, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['weightage' => 'equal_weight_rebalanced']);
    run($bt);

    $trimSells = $bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')
        ->where('reason', 'Weight rebalance adjustment')->count();

    expect($trimSells)->toBeGreaterThan(0);
});

// ==========================================================================
// INVERSE VOLATILITY
// ==========================================================================

it('includes dma-protected holdings that fail entry filters in inverse volatility allocations', function (bool $executeNextDay, float $decisionVolatility, int $sameDayQuantity, int $nextDayQuantity) {
    $dates = tradingDates(5);

    foreach ($dates as $index => $date) {
        seedInstrument($date, 'A', $executeNextDay && $index === 4 ? 200 : 100, [
            'sharpe_return_one_year' => 5,
            'median_volume_one_year' => $index < 3 ? 50000000 : 0,
            'ma_50' => 90,
            'volatility_one_year' => match ($index) {
                3 => $decisionVolatility,
                4 => null,
                default => 0.4,
            },
        ]);
        seedInstrument($date, 'B', 100, ['sharpe_return_one_year' => 4, 'volatility_one_year' => 0.4]);
    }

    $backtest = makeBacktest(User::factory()->create(), [
        'initial_capital' => 120000,
        'max_stocks_to_hold' => 2,
        'weightage' => 'inverse_volatility',
        'cash_call' => 'cash_call_if_not_enough_stocks',
        'apply_hold_above_dma' => true,
        'hold_above_dma_period' => 50,
        'execute_next_trading_day' => $executeNextDay,
        'brokerage_rate' => 0,
        'stt_rate' => 0,
        'transaction_charges_rate' => 0,
        'sebi_charges_rate' => 0,
        'stamp_charges_rate' => 0,
    ]);
    app(RunBacktestAction::class)->execute($backtest);

    $expectedQuantity = $executeNextDay ? $nextDayQuantity : $sameDayQuantity;
    $executionPrice = $executeNextDay ? 200.0 : 100.0;
    $expectedTotalValue = $executeNextDay ? 180000.0 : 120000.0;
    $trades = $backtest->trades()->where('symbol', 'A')->orderBy('id')->get();
    $heldQuantity = $trades->where('trade_type', 'buy')->sum('quantity') - $trades->where('trade_type', 'sell')->sum('quantity');
    $adjustment = $backtest->trades()->where('symbol', 'A')->where('date', $dates[$executeNextDay ? 4 : 3])->first();
    $snapshot = $backtest->dailySnapshots()->orderByDesc('date')->first();

    expect((int) $trades->first()->quantity)->toBe(600)
        ->and((int) $heldQuantity)->toBe($expectedQuantity)
        ->and($adjustment)->not->toBeNull()
        ->and($adjustment->trade_type)->toBe($expectedQuantity > 600 ? 'buy' : 'sell')
        ->and((int) $adjustment->quantity)->toBe(abs($expectedQuantity - 600))
        ->and((float) $adjustment->price)->toBe($executionPrice)
        ->and($snapshot->holdings_count)->toBe(2)
        ->and((float) $snapshot->cash)->toBe(0.0)
        ->and((float) $snapshot->total_value)->toBe($expectedTotalValue);
})->with([false, true])->with([
    'lower volatility increases the allocation' => [0.1, 960, 720],
    'higher volatility reduces the allocation' => [0.8, 400, 300],
]);

it('still exits filtered inverse volatility holdings without dma protection or valid volatility', function (bool $executeNextDay, bool $holdAboveDma, float $dma, ?float $volatility) {
    $dates = tradingDates(5);

    foreach ($dates as $index => $date) {
        seedInstrument($date, 'A', 100, [
            'sharpe_return_one_year' => 5,
            'median_volume_one_year' => $index < 3 ? 50000000 : 0,
            'ma_50' => $dma,
            'volatility_one_year' => $index < 3 ? 0.4 : $volatility,
        ]);
        seedInstrument($date, 'B', 100, ['sharpe_return_one_year' => 4, 'volatility_one_year' => 0.4]);
    }

    $backtest = makeBacktest(User::factory()->create(), [
        'max_stocks_to_hold' => 2,
        'weightage' => 'inverse_volatility',
        'cash_call' => 'cash_call_if_not_enough_stocks',
        'apply_hold_above_dma' => $holdAboveDma,
        'hold_above_dma_period' => 50,
        'execute_next_trading_day' => $executeNextDay,
    ]);
    app(RunBacktestAction::class)->execute($backtest);

    $trades = $backtest->trades()->where('symbol', 'A')->get();
    $sales = $trades->where('trade_type', 'sell');

    expect($trades->where('trade_type', 'buy'))->not->toBeEmpty()
        ->and($sales)->toHaveCount(1)
        ->and($sales->first()->date->toDateString())->toBe($dates[$executeNextDay ? 4 : 3])
        ->and((int) $sales->sum('quantity'))->toBe((int) $trades->where('trade_type', 'buy')->sum('quantity'))
        ->and($backtest->dailySnapshots()->orderByDesc('date')->first()->holdings_count)->toBe(1);
})->with([false, true])->with([
    'hold rule disabled' => [false, 90.0, 0.4],
    'below dma' => [true, 110.0, 0.4],
    'equal to dma' => [true, 100.0, 0.4],
    'missing volatility' => [true, 90.0, null],
    'zero volatility' => [true, 90.0, 0.0],
]);

it('sells stocks whose volatility becomes null under inverse volatility weighting', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // C has valid volatility initially (gets bought), then becomes null at day 8 (should be sold)
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'volatility_one_year' => 0.3]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0, 'volatility_one_year' => 0.4]);
        seedInstrument($date, 'C', 300, [
            'sharpe_return_one_year' => 3.0,
            'volatility_one_year' => $i < 8 ? 0.5 : null, // valid → null
        ]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['weightage' => 'inverse_volatility']);
    run($bt);

    // C should be bought initially (valid vol) then sold when vol becomes null
    $cBuys = $bt->trades()->where('symbol', 'C')->where('trade_type', 'buy')->count();
    $cSells = $bt->trades()->where('symbol', 'C')->where('trade_type', 'sell')
        ->where('reason', 'like', '%volatility%')->count();

    expect($cBuys)->toBeGreaterThan(0, 'C should be bought initially (has valid vol)')
        ->and($cSells)->toBeGreaterThan(0, 'C should be sold when vol becomes null');
});

it('gives more weight to lower volatility stocks', function () {
    $dates = tradingDates(5);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // Same price, different vol → low vol should get more shares
    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'volatility_one_year' => 0.2]);
        seedInstrument($date, 'B', 100, ['sharpe_return_one_year' => 4.0, 'volatility_one_year' => 0.8]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['max_stocks_to_hold' => 2, 'weightage' => 'inverse_volatility']);
    run($bt);

    $aBuy = $bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->first();
    $bBuy = $bt->trades()->where('symbol', 'B')->where('trade_type', 'buy')->first();

    expect($aBuy->quantity)->toBeGreaterThan($bBuy->quantity);
});

// ==========================================================================
// CASH INTEREST
// ==========================================================================

it('cash with interest produces higher final value than without', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100 + $i, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200 + $i, ['sharpe_return_one_year' => 4.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);

    $withInterest = makeBacktest($user, ['max_stocks_to_hold' => 2, 'cash_return_rate' => 50]); // exaggerated
    $noInterest = makeBacktest($user, ['max_stocks_to_hold' => 2, 'cash_return_rate' => 0]);

    run($withInterest);
    run($noInterest);

    $lastWith = (float) $withInterest->dailySnapshots()->orderBy('date', 'desc')->first()->total_value;
    $lastWithout = (float) $noInterest->dailySnapshots()->orderBy('date', 'desc')->first()->total_value;

    expect($lastWith)->toBeGreaterThan($lastWithout);
});

// ==========================================================================
// CASH CALL: NOT ENOUGH STOCKS
// ==========================================================================

it('only exits failed stocks below the index DMA and sends proceeds to the selected asset', function (string $mode, bool $buysGold) {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', $dates[7], 6000);
    seedIndexRange($dates[8], end($dates), 3000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => $i < 8 ? 5.0 : 0.1]);
        seedInstrument($date, 'B', $i < 8 ? 200 : 400, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
        seedInstrument($date, 'GOLDBEES', 100, ['is_nifty_allcap' => false, 'ma_100' => 90]);
    }

    $bt = makeBacktest(User::factory()->create(), [
        'cash_call' => $mode,
        'cash_call_gold_dma_period' => 100,
        'worst_rank_held' => 3,
        'weightage' => 'equal_weight_rebalanced',
    ]);
    run($bt);

    $sells = $bt->trades()->where('date', $dates[8])->where('trade_type', 'sell')->pluck('symbol')->all();
    $buys = $bt->trades()->where('date', $dates[8])->where('trade_type', 'buy')->pluck('symbol')->all();

    expect($sells)->toBe(['A'])
        ->and($buys)->toBe($buysGold ? ['GOLDBEES'] : []);
})->with([
    ['only_exits_below_index_dma', false],
    ['only_exits_allocate_to_gold_below_index_dma', true],
    ['only_exits_allocate_to_gold_above_dma_below_index_dma', true],
]);

it('uses the configured gold DMA and adjusted price before buying gold', function (int $period, ?float $goldDma, bool $buysGold) {
    $dates = tradingDates(2);
    seedIndexRange('2010-01-01', '2011-01-04', 6000);
    seedIndexRange($dates[0], end($dates), 3000);

    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100);
        seedInstrument($date, 'GOLDBEES', 100, ['is_nifty_allcap' => false, 'ma_'.$period => $goldDma]);
    }

    $bt = makeBacktest(User::factory()->create(), [
        'cash_call' => 'only_exits_allocate_to_gold_above_dma_below_index_dma',
        'cash_call_gold_dma_period' => $period,
    ]);
    run($bt);

    expect($bt->trades()->where('symbol', 'GOLDBEES')->exists())->toBe($buysGold)
        ->and($bt->trades()->where('symbol', 'A')->exists())->toBeFalse();

    if (! $buysGold) {
        expect((float) $bt->dailySnapshots()->first()->cash)->toBe(1000000.0);
    }
})->with([
    'above 20 DMA' => [20, 90.0, true],
    'above 50 DMA' => [50, 90.0, true],
    'above 100 DMA' => [100, 90.0, true],
    'above 200 DMA' => [200, 90.0, true],
    'equal to DMA' => [100, 100.0, false],
    'below DMA despite higher raw price' => [100, 150.0, false],
    'missing DMA' => [100, null, false],
    'zero DMA' => [100, 0.0, false],
]);

it('uses decision-day index and gold signals but execution-day gold prices', function (float $decisionDma, float $executionDma, bool $buysGold) {
    $dates = tradingDates(2);
    seedIndexRange('2010-01-01', '2011-01-04', 6000);
    seedIndexRange($dates[0], $dates[0], 3000);
    seedIndexRange($dates[1], $dates[1], 7000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100);
        seedInstrument($date, 'GOLDBEES', $i === 0 ? 100 : 120, [
            'is_nifty_allcap' => false,
            'ma_100' => $i === 0 ? $decisionDma : $executionDma,
        ]);
    }

    $bt = makeBacktest(User::factory()->create(), [
        'cash_call' => 'only_exits_allocate_to_gold_above_dma_below_index_dma',
        'cash_call_gold_dma_period' => 100,
        'execute_next_trading_day' => true,
    ]);
    run($bt);

    $goldBuy = $bt->trades()->where('symbol', 'GOLDBEES')->first();
    expect($goldBuy !== null)->toBe($buysGold)
        ->and($bt->trades()->where('symbol', 'A')->exists())->toBeFalse();

    if ($buysGold) {
        expect((float) $goldBuy->price)->toBe(120.0)
            ->and($goldBuy->date->format('Y-m-d'))->toBe($dates[1]);
    }
})->with([
    'gold passes only on decision day' => [90.0, 150.0, true],
    'gold passes only on execution day' => [150.0, 90.0, false],
]);

it('retains existing gold when its DMA fails and sells gold when the index recovers', function () {
    $dates = tradingDates(15);
    seedIndexRange('2010-01-01', '2011-01-04', 6000);
    seedIndexRange($dates[0], $dates[12], 3000);
    seedIndexRange($dates[13], end($dates), 7000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100);
        seedInstrument($date, 'GOLDBEES', 100, ['is_nifty_allcap' => false, 'ma_50' => $i === 0 ? 90 : 150]);
    }

    $bt = makeBacktest(User::factory()->create(), [
        'cash_call' => 'only_exits_allocate_to_gold_above_dma_below_index_dma',
    ]);
    run($bt);

    expect($bt->trades()->where('symbol', 'GOLDBEES')->where('trade_type', 'buy')->count())->toBe(1)
        ->and($bt->trades()->where('symbol', 'GOLDBEES')->where('trade_type', 'sell')->first()->date->format('Y-m-d'))->toBe($dates[13])
        ->and($bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->first()->date->format('Y-m-d'))->toBe($dates[13]);
});

it('keeps cash when the gold execution price is missing or the gold trade is blocked', function (string $condition) {
    $dates = tradingDates(2);
    seedIndexRange('2010-01-01', '2011-01-04', 6000);
    seedIndexRange($dates[0], end($dates), 3000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100);
        if ($i === 1 && $condition === 'missing') {
            continue;
        }
        seedInstrument($date, 'GOLDBEES', 100, ['is_nifty_allcap' => false, 't_percent' => $i === 1 ? 5 : 1]);
    }

    $bt = makeBacktest(User::factory()->create(), [
        'cash_call' => 'only_exits_allocate_to_gold_above_dma_below_index_dma',
        'execute_next_trading_day' => true,
    ]);
    run($bt);

    expect($bt->trades()->count())->toBe(0)
        ->and((float) $bt->dailySnapshots()->orderByDesc('date')->first()->cash)->toBe(1000000.0);
})->with(['missing', 'circuit']);

it('applies cash call rules to forced-exit proceeds between rebalances', function (string $mode, bool $goldAboveDma, string $exitType) {
    $dates = tradingDates(7);
    seedIndexRange('2010-01-01', $dates[3], 6000);
    seedIndexRange($dates[4], end($dates), 3000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'series' => $exitType === 'BE' && $i >= 4 ? 'BE' : 'EQ']);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
        seedInstrument($date, 'GOLDBEES', 100, ['is_nifty_allcap' => false, 'ma_50' => $goldAboveDma ? 90 : 150]);
    }

    if ($exitType === 'demerger') {
        createCorporateAction('A', $dates[5], ['type' => CorporateActionTypeEnum::DEMERGER, 'description' => 'DEMERGER', 'ratio' => 'DEMERGER']);
    }

    $bt = makeBacktest(User::factory()->create(), ['cash_call' => $mode, 'exit_on_be_series' => $exitType === 'BE']);
    run($bt);

    $buys = $bt->trades()->where('date', $dates[4])->where('trade_type', 'buy')->pluck('symbol')->all();
    $buysGold = str_contains($mode, 'gold') && (! str_contains($mode, 'above_dma') || $goldAboveDma);

    expect($bt->trades()->where('date', $dates[4])->where('trade_type', 'sell')->pluck('symbol')->all())->toBe(['A'])
        ->and($buys)->toBe($buysGold ? ['GOLDBEES'] : []);
})->with([
    ['full_cash_below_index_dma', true],
    ['only_exits_below_index_dma', true],
    ['allocate_to_gold_below_index_dma', true],
    ['only_exits_allocate_to_gold_below_index_dma', true],
    ['only_exits_allocate_to_gold_above_dma_below_index_dma', true],
    ['only_exits_allocate_to_gold_above_dma_below_index_dma', false],
])->with(['demerger', 'BE']);

it('uses the previous trading day cash signal for next-day forced-exit replacements', function (bool $belowOnDecisionDay) {
    $dates = tradingDates(7);
    seedIndexRange('2010-01-01', $dates[3], 6000);
    seedIndexRange($dates[4], $dates[4], $belowOnDecisionDay ? 3000 : 7000);
    seedIndexRange($dates[5], end($dates), $belowOnDecisionDay ? 7000 : 3000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 'series' => $i >= 5 ? 'BE' : 'EQ']);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', $i === 5 ? 350 : 250, ['sharpe_return_one_year' => 2.0]);
    }

    $bt = makeBacktest(User::factory()->create(), [
        'cash_call' => 'full_cash_below_index_dma',
        'exit_on_be_series' => true,
        'execute_next_trading_day' => true,
    ]);
    run($bt);

    $buy = $bt->trades()->where('date', $dates[5])->where('trade_type', 'buy')->first();
    expect($buy === null)->toBe($belowOnDecisionDay);

    if (! $belowOnDecisionDay) {
        expect($buy->symbol)->toBe('D')
            ->and((float) $buy->price)->toBe(350.0);
    }
})->with([true, false]);

it('keeps no-cash-call holdings when no stocks pass the entry filters', function (string $weightage) {
    $dates = tradingDates(10);
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['median_volume_one_year' => $i < 8 ? 50000000 : 0]);
        seedInstrument($date, 'B', 200, ['median_volume_one_year' => $i < 8 ? 50000000 : 0]);
    }

    $bt = makeBacktest(User::factory()->create(), ['weightage' => $weightage]);
    run($bt);

    expect($bt->trades()->where('trade_type', 'sell')->count())->toBe(0)
        ->and($bt->dailySnapshots()->orderByDesc('date')->first()->holdings_count)->toBe(2)
        ->and((float) $bt->dailySnapshots()->orderByDesc('date')->first()->cash)->toBeLessThan(500);
})->with(['equal_weight', 'equal_weight_rebalanced', 'inverse_volatility']);

it('keeps replacement cash until rebalance when there is no unheld candidate', function (string $exitType) {
    $dates = tradingDates(10);
    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, [
            'sharpe_return_one_year' => 5.0,
            'series' => $exitType === 'BE' && $i >= 4 ? 'BE' : 'EQ',
            'median_volume_one_year' => $exitType === 'filter' && $i >= 8 ? 0 : 50000000,
        ]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
    }

    if ($exitType === 'demerger') {
        createCorporateAction('A', $dates[5], ['type' => CorporateActionTypeEnum::DEMERGER, 'description' => 'DEMERGER', 'ratio' => 'DEMERGER']);
    }

    $bt = makeBacktest(User::factory()->create(), ['exit_on_be_series' => $exitType === 'BE']);
    run($bt);

    $exitDate = $dates[$exitType === 'filter' ? 8 : 4];
    $cash = (float) $bt->dailySnapshots()->where('date', $exitDate)->first()->cash;
    expect($bt->trades()->where('date', $exitDate)->where('symbol', 'B')->where('trade_type', 'buy')->exists())->toBe($exitType === 'filter');

    if ($exitType === 'filter') {
        expect($cash)->toBeLessThan(500);
    } else {
        expect($cash)->toBeGreaterThan(400000);
    }
})->with(['filter', 'demerger', 'BE']);

it('keeps proportional cash when fewer stocks available than max slots', function () {
    $dates = tradingDates(5);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // 2 stocks, max_stocks = 5
    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);

    $noCash = makeBacktest($user, ['max_stocks_to_hold' => 5, 'cash_call' => 'no_cash_call']);
    $cashCall = makeBacktest($user, ['max_stocks_to_hold' => 5, 'cash_call' => 'cash_call_if_not_enough_stocks']);

    run($noCash);
    run($cashCall);

    $noCashSnap = $noCash->dailySnapshots()->orderBy('date')->first();
    $cashCallSnap = $cashCall->dailySnapshots()->orderBy('date')->first();

    $cashPct = (float) $cashCallSnap->cash / (float) $cashCallSnap->total_value * 100;

    expect((float) $cashCallSnap->cash)->toBeGreaterThan((float) $noCashSnap->cash)
        ->and($cashPct)->toBeGreaterThan(50);
});

// ==========================================================================
// NEGATIVE CASH GUARD
// ==========================================================================

it('never produces negative cash across volatile price movements with rebalancing', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100 + sin($i * 0.7) * 30, ['sharpe_return_one_year' => 5.0 - $i * 0.2]);
        seedInstrument($date, 'B', 200 + cos($i * 0.5) * 50, ['sharpe_return_one_year' => 4.0 + $i * 0.1]);
        seedInstrument($date, 'C', 150 + sin($i * 0.3) * 40, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 300 - $i * 3, ['sharpe_return_one_year' => 2.0 + $i * 0.15]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['max_stocks_to_hold' => 2, 'worst_rank_held' => 2, 'weightage' => 'equal_weight_rebalanced']);
    run($bt);

    $negativeCash = $bt->dailySnapshots()->where('cash', '<', -0.01)->count();
    expect($negativeCash)->toBe(0);
});

// ==========================================================================
// CIRCUIT-HIT TRADE SKIPPING
// ==========================================================================
// Rebalance day indices for tradingDates() with weekly/Mon: 0, 3, 8, 13, 18.

it('skips selling a held stock that is in circuit on the rebalance day and retries on the next rebalance', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A starts top-ranked but its sharpe drops from day 3 onward (would be sold).
    // On day 3 (first rebalance after entry), A's t_percent is 5.00 → sell skipped.
    // On day 8 (next rebalance), A's t_percent is normal → sold.
    foreach ($dates as $i => $date) {
        $aSharpe = $i < 3 ? 5.0 : 0.1;
        $aTPercent = $i === 3 ? 5.00 : 1.0;
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => $aSharpe, 't_percent' => $aTPercent]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 3.5]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['worst_rank_held' => 3]);
    run($bt);

    $aSells = $bt->trades()->where('symbol', 'A')->where('trade_type', 'sell')->get();
    expect($aSells)->toHaveCount(1)
        ->and($aSells->first()->date->format('Y-m-d'))->toBe($dates[8]);
});

it('substitutes the next-ranked stock for an entry candidate that is in circuit', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // Ranking by sharpe: A > B > C > D. max_stocks_to_hold=3.
    // On day 0, A is in circuit → A skipped, D slides in to fill the third slot.
    foreach ($dates as $i => $date) {
        $aTPercent = $i === 0 ? 5.00 : 1.0;
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 't_percent' => $aTPercent]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user);
    run($bt);

    $day0Buys = $bt->trades()->where('date', $dates[0])->where('trade_type', 'buy')->pluck('symbol')->all();
    expect($day0Buys)->not->toContain('A')
        ->and($day0Buys)->toContain('B')
        ->and($day0Buys)->toContain('C')
        ->and($day0Buys)->toContain('D');
});

it('anchors the circuit check to the execution day, ignoring decision-day circuits, when execute next trading day is enabled', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // Decision day = day 0; execution day = day 1. A is in circuit on day 0 only.
    // Circuit anchor is execution day → A trades on day 1.
    foreach ($dates as $i => $date) {
        $aTPercent = $i === 0 ? 5.00 : 1.0;
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 't_percent' => $aTPercent]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 300, ['sharpe_return_one_year' => 3.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['execute_next_trading_day' => true]);
    run($bt);

    $aBuys = $bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->count();
    expect($aBuys)->toBeGreaterThan(0);
});

it('skips entry when the stock is in circuit on the execution day under execute next trading day', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // Decision day = day 0 (clean); execution day = day 1 (A in circuit).
    // Circuit anchor is execution day → A entry skipped on day 1, D slides in.
    foreach ($dates as $i => $date) {
        $aTPercent = $i === 1 ? 5.00 : 1.0;
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 't_percent' => $aTPercent]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['execute_next_trading_day' => true]);
    run($bt);

    $aBuysOnDay1 = $bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->where('date', $dates[1])->count();
    expect($aBuysOnDay1)->toBe(0);
});

it('keeps a circuit-hit holding when full cash call sells everything', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', $dates[7], 6000);
    seedIndexRange($dates[8], end($dates), 3000);

    // Cash-call rebalance fires on day 8 (Mon, index has crashed below DMA20).
    // A is in circuit on day 8 → kept; B and C sold.
    foreach ($dates as $i => $date) {
        $aTPercent = $i === 8 ? 5.00 : 1.0;
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 't_percent' => $aTPercent]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 300, ['sharpe_return_one_year' => 3.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['cash_call' => 'full_cash_below_index_dma', 'cash_call_dma_period' => 20]);
    run($bt);

    $day8Sells = $bt->trades()->where('date', $dates[8])->where('trade_type', 'sell')->pluck('symbol')->all();
    expect($day8Sells)->toContain('B')
        ->and($day8Sells)->toContain('C')
        ->and($day8Sells)->not->toContain('A');

    $day8Snap = $bt->dailySnapshots()->where('date', $dates[8])->first();
    expect($day8Snap->holdings_count)->toBe(1);
});

it('skips the goldbees rotation buy when goldbees is in circuit on the rebalance day', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', $dates[7], 6000);
    seedIndexRange($dates[8], end($dates), 3000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        $goldTPercent = $i === 8 ? 5.00 : 1.0;
        seedInstrument($date, 'GOLDBEES', 2500, [
            'sharpe_return_one_year' => 0.1,
            'is_etf' => true,
            't_percent' => $goldTPercent,
        ]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['cash_call' => 'allocate_to_gold_below_index_dma', 'cash_call_dma_period' => 20]);
    run($bt);

    $day8GoldBuys = $bt->trades()
        ->where('date', $dates[8])
        ->where('symbol', 'GOLDBEES')
        ->where('trade_type', 'buy')
        ->count();
    expect($day8GoldBuys)->toBe(0);
});

it('does not skip trades when skip_circuit_trades is disabled', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $i => $date) {
        $aTPercent = $i === 0 ? 5.00 : 1.0;
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 't_percent' => $aTPercent]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['skip_circuit_trades' => false]);
    run($bt);

    $aBuysOnDay0 = $bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->where('date', $dates[0])->count();
    expect($aBuysOnDay0)->toBeGreaterThan(0);
});

it('flags every defined circuit threshold and skips entry', function (float $tPercent) {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A would be top-ranked but its t_percent on day 0 hits a circuit threshold.
    // Expected: A skipped on entry, D slides up to fill the third slot.
    foreach ($dates as $i => $date) {
        $aTPercent = $i === 0 ? $tPercent : 1.0;
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 't_percent' => $aTPercent]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user);
    run($bt);

    $aBuysOnDay0 = $bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->where('date', $dates[0])->count();
    expect($aBuysOnDay0)->toBe(0);
})->with([
    'upper 5%' => 5.00, 'upper 5% rounded down' => 4.99,
    'upper 10%' => 10.00, 'upper 10% rounded down' => 9.99,
    'upper 20%' => 20.00, 'upper 20% rounded down' => 19.99,
    'lower 5%' => -5.00, 'lower 5% rounded up' => -4.99,
    'lower 10%' => -10.00, 'lower 10% rounded up' => -9.99,
    'lower 20%' => -20.00, 'lower 20% rounded up' => -19.99,
]);

it('does not flag stocks just outside circuit thresholds', function (float $tPercent) {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $i => $date) {
        $aTPercent = $i === 0 ? $tPercent : 1.0;
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0, 't_percent' => $aTPercent]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user);
    run($bt);

    $aBuysOnDay0 = $bt->trades()->where('symbol', 'A')->where('trade_type', 'buy')->where('date', $dates[0])->count();
    expect($aBuysOnDay0)->toBeGreaterThan(0);
})->with([
    'just past upper 5%' => 5.01, 'just under upper 4.99' => 4.98,
    'just past upper 10%' => 10.01, 'just under upper 9.99' => 9.98,
    'just past upper 20%' => 20.01, 'just under upper 19.99' => 19.98,
    'just past lower 5%' => -5.01, 'just under lower 4.99' => -4.98,
    'just past lower 10%' => -10.01, 'just under lower 9.99' => -9.98,
    'just past lower 20%' => -20.01, 'just under lower 19.99' => -19.98,
]);

// ==========================================================================
// PER-TRADE-CYCLE STOCK PERFORMANCE
// ==========================================================================

it('records entry date, exit date, and holding days for a still-held position', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $i => $date) {
        seedInstrument($date, 'A', 100 + $i, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200 + $i, ['sharpe_return_one_year' => 4.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['max_stocks_to_hold' => 2]);
    run($bt);

    $perf = $bt->summaryMetrics->stock_performance['open_positions'];
    $a = collect($perf)->firstWhere('symbol', 'A');

    expect($a)->not->toBeNull()
        ->and($a['entry_date'])->toBe($dates[0])
        ->and($a['exit_date'])->toBeNull()
        ->and($a['still_held'])->toBeTrue()
        ->and($a['holding_days'])->toBeGreaterThan(0);
});

it('produces a separate trade cycle for each buy-sell round-trip on the same stock', function () {
    $dates = tradingDates(20);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // A starts top-ranked, drops out by day 8 (sold), then recovers by day 13 (re-bought).
    // Expected: two distinct positions for A.
    foreach ($dates as $i => $date) {
        $aSharpe = match (true) {
            $i < 8 => 5.0,
            $i < 13 => 0.1,
            default => 5.5,
        };
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => $aSharpe]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
        seedInstrument($date, 'C', 150, ['sharpe_return_one_year' => 3.0]);
        seedInstrument($date, 'D', 250, ['sharpe_return_one_year' => 2.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['max_stocks_to_hold' => 2, 'worst_rank_held' => 2]);
    run($bt);

    $performance = $bt->summaryMetrics->stock_performance;
    $perf = [...$performance['top_losers']['net_pnl'], ...$performance['open_positions']];
    $aPositions = collect($perf)->where('symbol', 'A')->values();

    expect($aPositions)->toHaveCount(2);

    $closed = $aPositions->firstWhere('still_held', false);
    expect($closed)->not->toBeNull()
        ->and($closed['entry_date'])->toBe($dates[0])
        ->and($closed['exit_date'])->not->toBeNull()
        ->and($closed['holding_days'])->toBeGreaterThan(0);
});

// ==========================================================================
// CONFIGURABLE TRANSACTION COSTS
// ==========================================================================

it('applies a configured brokerage rate to trades and still conserves money', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    // Flat prices: only charges reduce value, so conservation is exact.
    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, ['max_stocks_to_hold' => 2, 'brokerage_rate' => 0.5]);
    run($bt);

    $buy = $bt->trades()->where('trade_type', 'buy')->first();
    $expectedGst = ((float) $buy->brokerage + (float) $buy->transaction_charges + (float) $buy->sebi_charges) * 0.18;

    expect((float) $buy->brokerage)->toEqualWithDelta((float) $buy->gross_amount * 0.005, 0.01)
        // GST base includes the brokerage
        ->and((float) $buy->gst)->toEqualWithDelta($expectedGst, 0.02);

    $allCharges = (float) $bt->trades()->sum('total_charges');
    $lastSnap = $bt->dailySnapshots()->orderBy('date', 'desc')->first();
    expect(round((float) $lastSnap->total_value + $allCharges, 0))->toBe(1000000.0);
});

it('charges nothing on trades when every cost rate is zero', function () {
    $dates = tradingDates(10);
    seedIndexRange('2010-01-01', end($dates), 5000);

    foreach ($dates as $date) {
        seedInstrument($date, 'A', 100, ['sharpe_return_one_year' => 5.0]);
        seedInstrument($date, 'B', 200, ['sharpe_return_one_year' => 4.0]);
    }

    $user = User::factory()->create(['is_paid' => true]);
    $bt = makeBacktest($user, [
        'max_stocks_to_hold' => 2,
        'brokerage_rate' => 0,
        'stt_rate' => 0,
        'transaction_charges_rate' => 0,
        'sebi_charges_rate' => 0,
        'gst_rate' => 0,
        'stamp_charges_rate' => 0,
    ]);
    run($bt);

    expect($bt->trades()->count())->toBeGreaterThan(0)
        ->and((float) $bt->trades()->sum('total_charges'))->toBe(0.0);
});
