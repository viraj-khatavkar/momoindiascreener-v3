<?php

namespace App\Actions\Backtest;

use App\Models\BacktestNseInstrumentPrice;
use App\Models\MarketHeartbeat;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use stdClass;

class CalculateMarketHeartbeatAction
{
    /** @param  list<string>  $indices */
    public function execute(string $date, array $indices): void
    {
        $membershipColumns = array_map(fn (string $index): string => 'is_'.Str::replace('-', '_', $index), $indices);

        $prices = BacktestNseInstrumentPrice::query()
            ->where('date', $date)
            ->toBase()
            ->get([
                ...$membershipColumns,
                'ma_200', 'ma_100', 'ma_50', 'ma_20', 'away_from_high_all_time',
                'close_adjusted', 'absolute_return_one_year', 't_percent',
            ]);

        foreach ($indices as $position => $index) {
            $members = $prices->where($membershipColumns[$position], true);

            if ($members->isEmpty()) {
                continue;
            }

            $values = [];
            foreach ([200, 100, 50, 20] as $period) {
                $column = 'ma_'.$period;
                $values['percentage_above_'.$column] = $this->percentageMatching(
                    $members, $column, fn (stdClass $price): bool => $price->close_adjusted > $price->{$column},
                );
            }
            foreach (['zero' => 0, 'ten' => 10, 'hundred' => 100] as $label => $threshold) {
                $values['percentage_of_stocks_with_returns_one_year_above_'.$label] = $this->percentageMatching(
                    $members, 'absolute_return_one_year', fn (stdClass $price): bool => $price->absolute_return_one_year > $threshold,
                );
            }
            foreach (['ten' => -10, 'twenty' => -20, 'thirty' => -30] as $label => $threshold) {
                $values['percentage_of_stocks_within_'.$label.'_percent_of_ath'] = $this->percentageMatching(
                    $members, 'away_from_high_all_time', fn (stdClass $price): bool => $price->away_from_high_all_time > $threshold,
                );
            }

            $advances = $members->where('t_percent', '>', 0)->count();
            $declines = $members->where('t_percent', '<', 0)->count();

            MarketHeartbeat::updateOrInsert(['index' => $index, 'date' => $date], [
                ...$values,
                'advances' => $advances,
                'declines' => $declines,
                'advance_decline_ratio' => $advances / ($declines > 0 ? $declines : 1),
            ]);
        }
    }

    /**
     * @param  Collection<int, stdClass>  $members
     * @param  Closure(stdClass): bool  $matches
     */
    private function percentageMatching(Collection $members, string $column, Closure $matches): ?float
    {
        $available = $members->whereNotNull($column);

        return $available->isEmpty() ? null : $available->filter($matches)->count() / $available->count() * 100;
    }
}
