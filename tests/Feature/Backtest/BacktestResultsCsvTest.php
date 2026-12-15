<?php

use App\Enums\BacktestStatusEnum;
use App\Models\Backtest;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

function backtestCsvRows(TestResponse $response): array
{
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, $response->streamedContent());
    rewind($stream);
    $header = fgetcsv($stream, escape: '');
    $rows = [];
    while (($row = fgetcsv($stream, escape: '')) !== false) {
        $rows[] = array_combine($header, $row);
    }
    fclose($stream);

    return $rows;
}

it('streams one row per owned backtest with the saved results and the statistics from the results page', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $backtest = Backtest::factory()->for($user)->create([
        'name' => 'Momentum, "Top 10" – ₹', 'status' => BacktestStatusEnum::Completed, 'initial_capital' => 100000,
    ]);
    $backtest->summaryMetrics()->create([
        'start_date' => '2024-01-02', 'end_date' => '2024-01-04', 'cagr' => 0.1234,
        'max_drawdown' => -0.05, 'max_drawdown_start_date' => '2024-01-03', 'max_drawdown_end_date' => '2024-01-04',
        'sharpe_ratio' => 1.4321, 'sortino_ratio' => 2.3456, 'ulcer_index' => 3.4567, 'k_ratio' => -0.1234,
        'winners_percentage' => 50, 'profit_factor' => 2.5, 'total_trades' => 4, 'total_charges_paid' => 125.50,
        'final_value' => 125000, 'stock_performance' => ['closed' => [
            'count' => 2, 'winners' => 1, 'losers' => 1, 'breakeven' => 0, 'total_profit' => 2500,
            'total_loss' => 1000, 'net_pnl' => 1500, 'average_win' => 2500, 'average_loss' => -1000,
            'expectancy' => 750, 'average_holding_days' => 10.5,
        ]],
        'rolling_returns_one_year' => [['return' => 0.1], ['return' => -0.05], ['return' => 0], ['return' => 0.08]],
        'rolling_returns_three_year' => [['return' => 0.03]], 'rolling_returns_five_year' => [],
    ]);
    foreach ([2 => 100, 3 => 101, 4 => 99.99] as $day => $nav) {
        $backtest->dailySnapshots()->create([
            'date' => '2024-01-0'.$day, 'nav' => $nav, 'cash' => ($day - 2) * 25,
            'portfolio_value' => 100, 'total_value' => 100, 'holdings_count' => 1,
        ]);
    }
    Backtest::factory()->for($user)->create(['name' => '=1+1']);
    $other = Backtest::factory()->create(['is_public' => true, 'status' => BacktestStatusEnum::Completed]);
    $other->summaryMetrics()->create([
        'cagr' => 0.7, 'max_drawdown' => 0, 'total_trades' => 0, 'total_charges_paid' => 0, 'final_value' => 5000000,
    ]);

    $response = $this->actingAs($user)->get('/backtests/results.csv?search=Momentum&status=completed')
        ->assertSuccessful()->assertStreamed()->assertDownload('backtest-results.csv')
        ->assertHeader('X-Accel-Buffering', 'no');

    $rows = backtestCsvRows($response);
    expect($rows)->toHaveCount(2);
    [$pending, $result] = $rows;
    expect($pending['backtest_name'])->toBe("'=1+1")
        ->and($pending['status'])->toBe('pending')
        ->and($pending['cagr_pct'])->toBe('')
        ->and($pending['total_trades'])->toBe('')
        ->and($result)->toMatchArray([
            'backtest_name' => $backtest->name, 'backtest_id' => (string) $backtest->id, 'status' => 'completed',
            'start_date' => '2024-01-02', 'end_date' => '2024-01-04', 'cagr_pct' => '12.34',
            'max_drawdown_pct' => '-5', 'max_drawdown_start_date' => '2024-01-03', 'max_drawdown_end_date' => '2024-01-04',
            'annualized_volatility_pct' => '22.4499', 'sharpe_ratio' => '1.4321', 'sortino_ratio' => '2.3456',
            'calmar_ratio' => '2.468', 'ulcer_index' => '3.4567', 'k_ratio' => '-0.1234',
            'initial_capital' => '100000.00', 'final_value' => '125000.00', 'growth_multiple' => '1.25',
            'total_trades' => '4', 'total_charges_paid' => '125.50', 'charges_pct_of_capital' => '0.1255',
            'average_cash_pct' => '25', 'win_rate_pct' => '50', 'profit_factor' => '2.5',
            'completed_positions' => '2', 'winners' => '1', 'losers' => '1', 'breakeven' => '0',
            'total_profit' => '2500', 'total_loss' => '1000', 'net_pnl' => '1500', 'average_win' => '2500',
            'average_loss' => '-1000', 'expectancy' => '750', 'average_holding_days' => '10.5',
            'rolling_1y_min_pct' => '-5', 'rolling_1y_median_pct' => '4', 'rolling_1y_max_pct' => '10',
            'rolling_1y_positive_pct' => '50', 'rolling_3y_median_pct' => '3', 'rolling_5y_median_pct' => '',
        ]);
});

it('keeps zero results distinct from missing ratios and uses snapshot dates for older results', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $backtest = Backtest::factory()->for($user)->create(['status' => BacktestStatusEnum::Completed]);
    $backtest->summaryMetrics()->create([
        'cagr' => null, 'max_drawdown' => 0, 'total_trades' => 0, 'total_charges_paid' => 0, 'final_value' => 5000000,
    ]);
    foreach (['2024-02-01', '2024-02-02'] as $date) {
        $backtest->dailySnapshots()->create([
            'date' => $date, 'nav' => 100, 'portfolio_value' => 0, 'cash' => 5000000, 'total_value' => 5000000, 'holdings_count' => 0,
        ]);
    }

    [$result] = backtestCsvRows($this->actingAs($user)->get('/backtests/results.csv')->assertSuccessful());

    expect($result)->toMatchArray([
        'start_date' => '2024-02-01', 'end_date' => '2024-02-02', 'total_trades' => '0',
        'cagr_pct' => '', 'max_drawdown_pct' => '0', 'calmar_ratio' => '', 'annualized_volatility_pct' => '',
        'sortino_ratio' => '', 'sharpe_ratio' => '', 'profit_factor' => '', 'completed_positions' => '',
    ]);
});

it('downloads just the CSV header when the account has no backtests', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $response = $this->actingAs($user)->get('/backtests/results.csv')->assertSuccessful()->assertStreamed();
    expect($response->streamedContent())->toStartWith('backtest_name,')
        ->and(backtestCsvRows($response))->toBe([]);
});

it('streams hundreds of results in consistent batches while another connection replaces saved values', function () {
    $config = DB::connection()->getConfig();
    unset($config['name']);
    config([
        'database.connections.results_reader' => [...$config, 'isolation_level' => 'READ COMMITTED'],
        'database.connections.results_writer' => $config,
    ]);
    $writer = DB::connection('results_writer');
    $user = User::factory()->connection('results_writer')->create(['is_paid' => true]);

    try {
        $ids = $writer->transaction(function () use ($user, $writer) {
            $ids = Backtest::factory()->connection('results_writer')->count(201)
                ->create(['user_id' => $user->id, 'status' => BacktestStatusEnum::Completed])->modelKeys();
            $writer->table('backtest_summary_metrics')->insert(array_map(fn (int $id) => [
                'backtest_id' => $id, 'cagr' => 0.12, 'max_drawdown' => -0.2,
                'total_trades' => 1, 'total_charges_paid' => 10, 'final_value' => 5600000,
            ], $ids));
            foreach (['2024-01-02', '2024-01-03', '2024-01-04'] as $date) {
                $writer->table('backtest_daily_snapshots')->insert(array_map(fn (int $id) => [
                    'backtest_id' => $id, 'date' => $date, 'nav' => 100 + $id, 'cash' => 20,
                    'portfolio_value' => 80, 'total_value' => 100, 'holdings_count' => 1,
                ], $ids));
            }

            return $ids;
        });

        $batches = 0;
        $dailyQueries = 0;
        DB::listen(function (QueryExecuted $query) use ($writer, $ids, &$batches, &$dailyQueries): void {
            if ($query->connectionName !== 'results_reader' || ! str_starts_with($query->sql, 'select')) {
                return;
            }
            if (str_contains($query->sql, 'backtest_daily_snapshots')) {
                $dailyQueries++;
            }
            if (! str_contains($query->sql, 'backtest_summary_metrics')) {
                return;
            }
            $batches++;
            if ($batches === 1) {
                $writer->table('backtest_summary_metrics')->whereIn('backtest_id', $ids)->update(['cagr' => 0.99]);
                $writer->table('backtest_daily_snapshots')->whereIn('backtest_id', $ids)->update(['cash' => 0]);
            }
        });

        $reader = (clone $user)->setConnection('results_reader');
        $response = $this->actingAs($reader)->get('/backtests/results.csv')->assertSuccessful()->assertStreamed();
        expect($batches)->toBe(0);
        $rows = backtestCsvRows($response);

        expect($batches)->toBeGreaterThan(1)->toBeLessThan(20)
            ->and($dailyQueries)->toBe($batches)
            ->and(array_column($rows, 'backtest_id'))->toBe(array_map('strval', array_reverse($ids)))
            ->and(array_unique(array_column($rows, 'cagr_pct')))->toBe(['12'])
            ->and(array_unique(array_column($rows, 'average_cash_pct')))->toBe(['20'])
            ->and(array_unique(array_column($rows, 'annualized_volatility_pct')))->toBe(['0'])
            ->and($writer->table('backtest_summary_metrics')->whereIn('backtest_id', $ids)->where('cagr', 0.99)->count())->toBe(201);
    } finally {
        $user->backtests()->delete();
        $user->delete();
        DB::purge('results_reader');
        DB::purge('results_writer');
    }
});

it('requires paid, verified access to download all results', function (?User $user, string $redirect) {
    if ($user !== null) {
        $this->actingAs($user);
    }

    $this->get('/backtests/results.csv')->assertRedirect($redirect);
})->with([
    'guest' => [null, '/login'],
    'free account' => [fn () => User::factory()->create(['is_paid' => false]), '/pricing'],
    'unverified' => [fn () => User::factory()->unverified()->create(['is_paid' => true]), '/email/verify'],
]);
