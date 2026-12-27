<?php

namespace App\Actions\Backtest;

use App\Models\Backtest;
use App\Models\BacktestNseInstrumentPrice;
use Illuminate\Database\Eloquent\Builder;

/** The same comparisons drive decision-day eligibility and the reasons in the trade log. */
final class BacktestFilterRules
{
    private const WINDOWS = [
        'positive_days_percent_one_year' => '1Y',
        'positive_days_percent_nine_months' => '9M',
        'positive_days_percent_six_months' => '6M',
        'positive_days_percent_three_months' => '3M',
        'positive_days_percent_one_months' => '1M',
    ];

    public const KEYS = [
        'minimum_return_one_year', 'ignore_above_beta', 'away_from_high_one_year', 'away_from_high_all_time',
        'above_ma_200', 'above_ma_100', 'above_ma_50', 'above_ma_20',
        'below_ma_200', 'below_ma_100', 'below_ma_50', 'below_ma_20',
        'above_ema_200', 'above_ema_100', 'above_ema_50', 'above_ema_20',
        'below_ema_200', 'below_ema_100', 'below_ema_50', 'below_ema_20',
        'positive_days_percent_one_year', 'positive_days_percent_nine_months', 'positive_days_percent_six_months',
        'positive_days_percent_three_months', 'positive_days_percent_one_months',
    ];

    /** @var array<string, array{string, string, float|string, string}> Numeric thresholds are bound values, strings are MA column names. */
    private array $conditions = [];

    /** @param  'entry'|'exit'  $phase */
    public function __construct(Backtest $backtest, string $phase)
    {
        if ($backtest->ignore_above_beta < 100) {
            $this->conditions['ignore_above_beta'] = ['beta', '<=', (float) $backtest->ignore_above_beta, 'Beta too high'];
        }
        if ($backtest->minimum_return_one_year > -100) {
            $this->conditions['minimum_return_one_year'] = ['absolute_return_one_year', '>', (float) $backtest->minimum_return_one_year, 'Return below minimum'];
        }
        foreach (['ma', 'ema'] as $type) {
            if (! $backtest->{'apply_'.$type}) {
                continue;
            }
            foreach ([200, 100, 50, 20] as $period) {
                $column = $type.'_'.$period;
                foreach (['above' => '>', 'below' => '<'] as $direction => $operator) {
                    $key = $direction.'_'.$column;
                    if ($backtest->$key) {
                        $reason = ($direction === 'above' ? 'Below ' : 'Above ').$period.'-day '.strtoupper($type);
                        $this->conditions[$key] = ['close_adjusted', $operator, $column, $reason];
                    }
                }
            }
        }
        foreach (['away_from_high_one_year' => '1Y high', 'away_from_high_all_time' => 'ATH'] as $key => $label) {
            $this->conditions[$key] = [$key, '>', -(float) $backtest->$key, 'Too far from '.$label];
        }
        foreach (self::WINDOWS as $key => $period) {
            $this->conditions[$key] = [$key, '>=', (float) $backtest->$key, 'Positive days below minimum ('.$period.')'];
        }

        // Older strategies have no overrides. Their enabled filters apply on both sides.
        foreach ($backtest->filter_scopes ?? [] as $key => $scope) {
            if ($scope !== $phase) {
                unset($this->conditions[$key]);
            }
        }
    }

    public function differsFrom(self $other): bool
    {
        return $this->conditions !== $other->conditions;
    }

    public function apply(Builder $query): void
    {
        foreach ($this->conditions as [$column, $operator, $threshold]) {
            if (is_string($threshold)) {
                $query->whereColumn($column, $operator, $threshold);
            } else {
                $query->where($column, $operator, $threshold);
            }
        }
    }

    /** @return list<string> */
    public function failures(BacktestNseInstrumentPrice $stock): array
    {
        $failures = [];
        foreach ($this->conditions as [$column, $operator, $threshold, $reason]) {
            $value = $stock->$column;
            $limit = is_string($threshold) ? $stock->$threshold : $threshold;
            if ($value === null || $limit === null) {
                $missingColumn = $value === null || ! is_string($threshold) ? $column : $threshold;
                $failures[] = 'Missing '.str_replace('_', ' ', $missingColumn).' data';

                continue;
            }
            $failed = match ($operator) {
                '>' => $value <= $limit,
                '<' => $value >= $limit,
                '>=' => $value < $limit,
                '<=' => $value > $limit,
            };
            if ($failed) {
                $failures[] = match ($column) {
                    'close_adjusted' => $reason,
                    'beta' => $reason.' ('.$value.' > '.number_format($limit, 2, '.', '').')',
                    default => $reason.' ('.$value.'%)',
                };
            }
        }

        return $failures;
    }
}
