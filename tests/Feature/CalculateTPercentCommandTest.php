<?php

use App\Models\BacktestNseInstrumentPrice;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

it('calculates returns only for the selected symbol and date using its previous trading price', function () {
    $previous = createBacktestPriceRow('TCS', '2022-01-07', [
        'close_adjusted' => 100,
        't_percent' => 7,
        't_percent_raw' => 0.07,
    ]);
    $selected = createBacktestPriceRow('TCS', '2022-01-10', ['close_adjusted' => 110]);
    $other = createBacktestPriceRow('WIPRO', '2022-01-10', [
        'close_adjusted' => 80,
        't_percent' => 3,
        't_percent_raw' => 0.03,
    ]);
    $later = createBacktestPriceRow('TCS', '2022-01-11', ['close_adjusted' => 120]);

    $this->artisan('backtest:calculate-t-percent', ['--date' => '2022-01-10', '--symbol' => 'TCS'])
        ->assertSuccessful();

    expect((float) $selected->fresh()->t_percent)->toBe(10.0)
        ->and((float) $selected->fresh()->t_percent_raw)->toBe(0.1)
        ->and((float) $previous->fresh()->t_percent)->toBe(7.0)
        ->and((float) $previous->fresh()->t_percent_raw)->toBe(0.07)
        ->and((float) $other->fresh()->t_percent)->toBe(3.0)
        ->and((float) $other->fresh()->t_percent_raw)->toBe(0.03)
        ->and((float) $later->fresh()->t_percent)->toBe(0.0);
});

it('still calculates all symbols when the symbol option is omitted', function () {
    createBacktestPriceRow('TCS', '2022-01-07', ['close_adjusted' => 100]);
    createBacktestPriceRow('WIPRO', '2022-01-07', ['close_adjusted' => 200]);
    $tcs = createBacktestPriceRow('TCS', '2022-01-10', ['close_adjusted' => 110]);
    $wipro = createBacktestPriceRow('WIPRO', '2022-01-10', ['close_adjusted' => 180]);
    $first = createBacktestPriceRow('NEW', '2022-01-10', ['close_adjusted' => 50, 't_percent' => 99]);

    $this->artisan('backtest:calculate-t-percent', ['--date' => '2022-01-10'])->assertSuccessful();

    expect((float) $tcs->fresh()->t_percent)->toBe(10.0)
        ->and((float) $wipro->fresh()->t_percent)->toBe(-10.0)
        ->and((float) $first->fresh()->t_percent)->toBe(0.0)
        ->and((float) $first->fresh()->t_percent_raw)->toBe(0.0);
});

it('calculates a full date in batches and uses the last quote across a trading gap', function () {
    $date = '2026-12-02';
    createBacktestPriceRow('GAPPED', '2026-11-20', ['close_adjusted' => 400]);
    createBacktestPriceRow('GAPPED', '2026-11-26', ['close_adjusted' => 80]);
    createBacktestPriceRow('OTHER', '2026-12-01', ['close_adjusted' => 200]);

    $first = createBacktestPriceRow('FIRST', $date, ['close_adjusted' => 50, 't_percent' => 99, 't_percent_raw' => 0.99]);
    $attributes = $first->getAttributes();
    unset($attributes['id']);
    $rows = [];
    foreach (range(1, 499) as $i) {
        $rows[] = ['symbol' => "NEW{$i}"] + $attributes;
    }
    BacktestNseInstrumentPrice::query()->insert($rows);
    $last = createBacktestPriceRow('GAPPED', $date, ['close_adjusted' => 100.23]);

    $priceReads = 0;
    DB::listen(function (QueryExecuted $query) use (&$priceReads): void {
        if (str_starts_with($query->sql, 'select') && str_contains($query->sql, 'backtest_nse_instrument_prices')) {
            $priceReads++;
        }
    });
    $this->artisan('backtest:calculate-t-percent', ['--date' => $date])->assertSuccessful();

    expect($priceReads)->toBe(2)
        ->and(BacktestNseInstrumentPrice::where('date', $date)->where('t_percent', 0)->where('t_percent_raw', 0)->count())->toBe(500)
        ->and($last->fresh()->t_percent)->toBe('25.29')
        ->and($last->fresh()->t_percent_raw)->toBe('0.2528750000');
});

it('rolls back the date if a previous closing price makes a return undefined', function () {
    createBacktestPriceRow('VALID', '2026-12-01', ['close_adjusted' => 100]);
    createBacktestPriceRow('ZERO', '2026-12-01', ['close_adjusted' => 0]);
    $first = createBacktestPriceRow('VALID', '2026-12-02', ['close_adjusted' => 110, 't_percent' => 7, 't_percent_raw' => 0.07]);
    createBacktestPriceRow('ZERO', '2026-12-02', ['close_adjusted' => 50]);

    expect(fn () => Artisan::call('backtest:calculate-t-percent', ['--date' => '2026-12-02']))->toThrow(DivisionByZeroError::class);
    expect($first->fresh()->t_percent)->toBe('7.00')
        ->and($first->fresh()->t_percent_raw)->toBe('0.0700000000');
});
