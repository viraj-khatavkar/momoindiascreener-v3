<?php

namespace App\Actions\Backtest;

use App\Models\BacktestDailySnapshot;
use App\Models\BacktestSummaryMetric;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use stdClass;

class WriteBacktestResultsCsvAction
{
    private const BATCH_SIZE = 25;

    /** @param resource $out */
    public function execute(User $user, $out): void
    {
        fputcsv($out, [
            'backtest_name', 'backtest_id', 'status', 'start_date', 'end_date',
            'cagr_pct', 'max_drawdown_pct', 'max_drawdown_start_date', 'max_drawdown_end_date',
            'annualized_volatility_pct', 'sharpe_ratio', 'sortino_ratio', 'calmar_ratio', 'ulcer_index', 'k_ratio',
            'initial_capital', 'final_value', 'growth_multiple', 'total_trades', 'total_charges_paid', 'charges_pct_of_capital',
            'average_cash_pct', 'win_rate_pct', 'profit_factor', 'completed_positions', 'winners', 'losers', 'breakeven',
            'total_profit', 'total_loss', 'net_pnl', 'average_win', 'average_loss', 'expectancy', 'average_holding_days',
            'rolling_1y_min_pct', 'rolling_1y_median_pct', 'rolling_1y_max_pct', 'rolling_1y_positive_pct',
            'rolling_3y_min_pct', 'rolling_3y_median_pct', 'rolling_3y_max_pct', 'rolling_3y_positive_pct',
            'rolling_5y_min_pct', 'rolling_5y_median_pct', 'rolling_5y_max_pct', 'rolling_5y_positive_pct',
        ], escape: '');

        $user->backtests()->toBase()
            ->leftJoin((new BacktestSummaryMetric)->getTable().' as metrics', 'metrics.backtest_id', '=', 'backtests.id')
            ->select([
                'backtests.id', 'backtests.name', 'backtests.status', 'backtests.initial_capital',
                'metrics.backtest_id', 'metrics.start_date', 'metrics.end_date', 'metrics.cagr', 'metrics.max_drawdown',
                'metrics.max_drawdown_start_date', 'metrics.max_drawdown_end_date', 'metrics.sharpe_ratio', 'metrics.sortino_ratio',
                'metrics.ulcer_index', 'metrics.k_ratio', 'metrics.final_value', 'metrics.total_trades', 'metrics.total_charges_paid',
                'metrics.winners_percentage', 'metrics.profit_factor', 'metrics.stock_performance->closed as closed',
            ])
            ->selectRaw(<<<'SQL'
                JSON_EXTRACT(metrics.rolling_returns_one_year, '$[*].return') as returns_1y,
                JSON_EXTRACT(metrics.rolling_returns_three_year, '$[*].return') as returns_3y,
                JSON_EXTRACT(metrics.rolling_returns_five_year, '$[*].return') as returns_5y
                SQL)
            ->chunkByIdDesc(self::BATCH_SIZE, function (Collection $batch) use ($user, $out): void {
                $daily = $this->dailyStatistics($user->getConnection(), $batch->pluck('backtest_id')->filter());

                foreach ($batch as $backtest) {
                    fputcsv($out, $this->row($backtest, $daily->get($backtest->id)), escape: '');
                }

                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }, 'backtests.id', 'id');
    }

    /** @return Collection<int, stdClass> */
    private function dailyStatistics(Connection $connection, Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        // Keep the daily series in MySQL. Only one aggregate per saved run crosses the connection.
        $daily = $connection->table((new BacktestDailySnapshot)->getTable())
            ->whereIn('backtest_id', $ids)
            ->select(['backtest_id', 'date', 'nav', 'cash', 'total_value'])
            ->selectRaw('LAG(nav) OVER (PARTITION BY backtest_id ORDER BY date) as previous_nav');

        return $connection->query()->fromSub($daily, 'daily')
            ->select('backtest_id')
            ->selectRaw('MIN(date) as start_date, MAX(date) as end_date')
            ->selectRaw('STDDEV_SAMP(CASE WHEN previous_nav > 0 THEN (nav - previous_nav) / previous_nav END) * SQRT(252) as volatility')
            ->selectRaw('AVG(CASE WHEN total_value > 0 THEN cash / total_value ELSE 0 END) as average_cash')
            ->groupBy('backtest_id')->havingRaw('COUNT(*) >= 2')
            ->get()->keyBy('backtest_id');
    }

    private function row(stdClass $result, ?stdClass $daily): array
    {
        $name = preg_match('/^\s*[=+\-@]|^[\t\r\n]/u', $result->name) ? "'".$result->name : $result->name;
        $closed = json_decode($result->closed ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $capital = $result->backtest_id !== null ? $result->initial_capital : null;
        $drawdown = abs((float) $result->max_drawdown);
        $calmar = $result->cagr !== null && $drawdown > 0 ? $result->cagr / $drawdown : null;

        return [
            $name, $result->id, $result->status, $result->start_date ?? $daily?->start_date, $result->end_date ?? $daily?->end_date,
            $this->percent($result->cagr), $this->percent($result->max_drawdown), $result->max_drawdown_start_date, $result->max_drawdown_end_date,
            $this->percent($daily?->volatility), $result->sharpe_ratio, $result->sortino_ratio,
            $calmar !== null && is_finite($calmar) ? round($calmar, 4) : null,
            $result->ulcer_index, $result->k_ratio, $capital, $result->final_value,
            $capital > 0 ? round($result->final_value / $capital, 4) : null,
            $result->total_trades, $result->total_charges_paid,
            $capital > 0 ? $this->percent($result->total_charges_paid / $capital) : null,
            $this->percent($daily?->average_cash),
            $result->winners_percentage !== null ? (float) $result->winners_percentage : null, $result->profit_factor,
            $closed['count'] ?? null, $closed['winners'] ?? null, $closed['losers'] ?? null, $closed['breakeven'] ?? null,
            $closed['total_profit'] ?? null, $closed['total_loss'] ?? null, $closed['net_pnl'] ?? null,
            $closed['average_win'] ?? null, $closed['average_loss'] ?? null, $closed['expectancy'] ?? null, $closed['average_holding_days'] ?? null,
            ...$this->rollingStatistics($result->returns_1y),
            ...$this->rollingStatistics($result->returns_3y),
            ...$this->rollingStatistics($result->returns_5y),
        ];
    }

    private function rollingStatistics(?string $json): array
    {
        $returns = json_decode($json ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        $count = count($returns);
        if ($count === 0) {
            return [null, null, null, null];
        }

        sort($returns, SORT_NUMERIC);
        $middle = intdiv($count, 2);
        $median = $count % 2 === 0 ? ($returns[$middle - 1] + $returns[$middle]) / 2 : $returns[$middle];

        return [
            $this->percent($returns[0]), $this->percent($median), $this->percent($returns[$count - 1]),
            $this->percent(count(array_filter($returns, fn ($value) => $value > 0)) / $count),
        ];
    }

    private function percent(?float $ratio): ?float
    {
        return $ratio !== null && is_finite($ratio * 100) ? round($ratio * 100, 4) : null;
    }
}
