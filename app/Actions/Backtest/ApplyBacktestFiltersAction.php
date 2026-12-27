<?php

namespace App\Actions\Backtest;

use App\Actions\RankInstrumentsAction;
use App\Actions\SelectUniqueEtfsAction;
use App\Enums\ApplyFiltersOnOptionEnum;
use App\Enums\NseIndexEnum;
use App\Models\Backtest;
use App\Models\BacktestNseInstrumentPrice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ApplyBacktestFiltersAction
{
    public function __construct(
        private RankInstrumentsAction $rankInstruments,
        private SelectUniqueEtfsAction $uniqueEtfs,
    ) {}

    public function execute(Backtest $backtest, $date): Collection
    {
        return $this->forDecision($backtest, $date)['stocks'];
    }

    /**
     * Rank retained holdings alongside eligible entrants. Keep their permission
     * to buy more separate from their eligibility to stay in the portfolio.
     *
     * @param  list<string>  $heldSymbols
     * @return array{stocks: Collection<int, BacktestNseInstrumentPrice>, blockedBuys: list<string>, liquidity: ?array}
     */
    public function forDecision(Backtest $backtest, $date, array $heldSymbols = []): array
    {
        $liquidity = $this->relativeLiquidity($backtest, $date);
        $query = BacktestNseInstrumentPrice::query()
            ->select($this->requiredColumns($backtest))
            ->where('date', $date)
            ->where($backtest->index->isIndexFieldName(), true)
            ->whereNotNull($backtest->sort_by)
            ->orderBy($backtest->sort_by, $backtest->sort_direction)
            ->orderBy('symbol');

        if ($backtest->apply_factor_two) {
            $query->whereNotNull($backtest->factor_two_sort_by);
        }
        if ($backtest->apply_factor_three) {
            $query->whereNotNull($backtest->factor_three_sort_by);
        }
        if ($backtest->apply_filters_on !== ApplyFiltersOnOptionEnum::ALL) {
            $query->whereIn('id', $this->fetchTopDecileIds($backtest, $date));
        }

        $this->applyCommonFilters($query, $backtest);
        if ($liquidity === null) {
            $query->where('median_volume_one_year', '>=', $backtest->median_volume_one_year);
        } elseif ($liquidity['effective'] === null) {
            $query->whereRaw('1 = 0');
        } else {
            $query->where('median_volume_one_year', '>=', $liquidity['effective']);
        }

        $entry = new BacktestFilterRules($backtest, 'entry');
        $exit = $heldSymbols !== [] && $backtest->filter_scopes ? new BacktestFilterRules($backtest, 'exit') : $entry;
        $separateRules = $entry->differsFrom($exit);
        $blockedBuys = [];
        if ($separateRules) {
            $adds = (clone $query)->whereIn('symbol', $heldSymbols)->reorder();
            $entry->apply($adds);
            $blockedBuys = array_values(array_diff($heldSymbols, $adds->toBase()->select('symbol')->pluck('symbol')->all()));

            $query->where(function (Builder $either) use ($entry, $exit, $heldSymbols): void {
                $either->where(function (Builder $new) use ($entry, $heldSymbols): void {
                    $entry->apply($new->whereNotIn('symbol', $heldSymbols));
                })->orWhere(function (Builder $held) use ($exit, $heldSymbols): void {
                    $exit->apply($held->whereIn('symbol', $heldSymbols));
                });
            });
        } else {
            $entry->apply($query);
        }

        $stocks = $this->uniqueEtfsPerIndex($query->get(), $backtest);
        if ($liquidity !== null && $heldSymbols !== [] && ! $separateRules) {
            // The no-candidate fallback may retain stocks outside today's liquidity cutoff.
            $blockedBuys = array_values(array_diff($heldSymbols, $stocks->pluck('symbol')->all()));
        }
        if ($backtest->apply_factor_two || $backtest->apply_factor_three) {
            $stocks = $this->rankInstruments->execute($stocks, $backtest);
        }

        foreach ($stocks as $index => $stock) {
            $stock->rank = $index + 1;
        }

        return ['stocks' => $stocks, 'blockedBuys' => $blockedBuys, 'liquidity' => $liquidity];
    }

    /**
     * Use the complete dated universe, before decile, series or strategy filters.
     * Only one numeric column for a single session is needed.
     *
     * @return array{date: string, cutoff: ?int, effective: ?int, qualifying: int, universe: int}|null
     */
    private function relativeLiquidity(Backtest $backtest, $date): ?array
    {
        $percent = $backtest->liquidity_top_percent;
        if ($percent === null) {
            return null;
        }

        $values = BacktestNseInstrumentPrice::query()
            ->where('date', $date)
            ->where($backtest->index->isIndexFieldName(), true)
            ->where('median_volume_one_year', '>', 0)
            ->orderByDesc('median_volume_one_year')->toBase()->pluck('median_volume_one_year');

        $count = $values->count();
        $cutoff = $count > 0 ? (int) $values[(int) ceil($count * $percent / 100) - 1] : null;
        $effective = $cutoff === null ? null : max($cutoff, (int) $backtest->liquidity_floor);

        return [
            'date' => (string) $date,
            'cutoff' => $cutoff,
            'effective' => $effective,
            'qualifying' => $values->filter(fn ($value) => $value >= $effective)->count(),
            'universe' => $count,
        ];
    }

    /**
     * Filters run in SQL; only ranking and execution values need to be hydrated.
     *
     * @return list<string>
     */
    private function requiredColumns(Backtest $backtest): array
    {
        $columns = [
            'id', 'date', 'symbol', 'name', 'series',
            'close_adjusted', 'close_raw', 'volatility_one_year',
            $backtest->sort_by,
        ];

        if ($backtest->apply_factor_two) {
            $columns[] = $backtest->factor_two_sort_by;
        }

        if ($backtest->apply_factor_three) {
            $columns[] = $backtest->factor_three_sort_by;
        }

        if ($backtest->index === NseIndexEnum::NIFTY_ETF && $backtest->unique_etf_per_index) {
            $columns[] = 'median_volume_one_year';
        }

        return array_values(array_unique($columns));
    }

    /** @return Collection<int, BacktestNseInstrumentPrice> */
    private function uniqueEtfsPerIndex(Collection $instruments, Backtest $backtest): Collection
    {
        return $backtest->index === NseIndexEnum::NIFTY_ETF && $backtest->unique_etf_per_index
            ? $this->uniqueEtfs->execute($instruments)
            : $instruments;
    }

    protected function fetchTopDecileIds(Backtest $backtest, $date): array
    {
        $constituentCount = $backtest->index->numberOfConstituents()
            ?? BacktestNseInstrumentPrice::query()->where('date', $date)->where('is_nifty_fno', true)->count();
        $query = BacktestNseInstrumentPrice::query()
            ->where('date', $date)
            ->whereNotNull($backtest->sort_by)
            ->where($backtest->index->isIndexFieldName(), true);

        return $query->orderBy($backtest->sort_by, $backtest->sort_direction)
            ->orderBy('symbol')
            ->select('id')
            ->limit(
                match ($backtest->apply_filters_on) {
                    ApplyFiltersOnOptionEnum::TOP_DECILE => 0.1 * $constituentCount,
                    ApplyFiltersOnOptionEnum::TOP_TWO_DECILE => 0.2 * $constituentCount,
                    ApplyFiltersOnOptionEnum::TOP_THREE_DECILE => 0.3 * $constituentCount,
                    ApplyFiltersOnOptionEnum::TOP_FOUR_DECILE => 0.4 * $constituentCount,
                    ApplyFiltersOnOptionEnum::TOP_FIVE_DECILE => 0.5 * $constituentCount,
                    ApplyFiltersOnOptionEnum::TOP_50 => 50,
                    ApplyFiltersOnOptionEnum::TOP_100 => 100,
                }
            )
            ->pluck('id')
            ->toArray();
    }

    private function applyCommonFilters(Builder $query, Backtest $backtest): void
    {
        $this->circuitDaysFilters($query, $backtest);
        $this->priceRangeFilters($query, $backtest);
        $this->seriesFilter($query, $backtest);
        $this->customFilters($query, $backtest);

        if ($backtest->apply_marketcap) {
            $query->whereBetween('marketcap', [$backtest->marketcap_from, $backtest->marketcap_to]);
        }
        if ($backtest->apply_pe) {
            $query->whereBetween('price_to_earnings', [$backtest->price_to_earnings_from, $backtest->price_to_earnings_to]);
        }
    }

    protected function circuitDaysFilters(Builder $query, Backtest $backtest)
    {
        return $query->where('circuits_one_year', '<=', $backtest->circuits_one_year)
            ->where('circuits_nine_months', '<=', $backtest->circuits_nine_months)
            ->where('circuits_six_months', '<=', $backtest->circuits_six_months)
            ->where('circuits_three_months', '<=', $backtest->circuits_three_months)
            ->where('circuits_one_months', '<=', $backtest->circuits_one_months);
    }

    protected function seriesFilter(Builder $query, Backtest $backtest)
    {
        $series = [];

        if ($backtest->series_eq) {
            $series[] = 'EQ';
        }

        if ($backtest->series_be) {
            $series[] = 'BE';
        }

        if (empty($series)) {
            return $query;
        }

        return $query->whereIn('series', $series);
    }

    protected function priceRangeFilters(Builder $query, Backtest $backtest)
    {
        return $query->where('close_raw', '>=', $backtest->price_from)
            ->where('close_raw', '<=', $backtest->price_to);
    }

    protected function customFilters(Builder $query, Backtest $backtest)
    {
        return $query->when($backtest->apply_custom_filter_one, function (Builder $query) use ($backtest) {
            return $query->whereRaw("{$backtest->custom_filter_one_value_one} {$backtest->custom_filter_one_operator} {$backtest->custom_filter_one_value_two}");
        })->when($backtest->apply_custom_filter_two, function (Builder $query) use ($backtest) {
            return $query->whereRaw("{$backtest->custom_filter_two_value_one} {$backtest->custom_filter_two_operator} {$backtest->custom_filter_two_value_two}");
        })->when($backtest->apply_custom_filter_three, function (Builder $query) use ($backtest) {
            return $query->whereRaw("{$backtest->custom_filter_three_value_one} {$backtest->custom_filter_three_operator} {$backtest->custom_filter_three_value_two}");
        })->when($backtest->apply_custom_filter_four, function (Builder $query) use ($backtest) {
            return $query->whereRaw("{$backtest->custom_filter_four_value_one} {$backtest->custom_filter_four_operator} {$backtest->custom_filter_four_value_two}");
        })->when($backtest->apply_custom_filter_five, function (Builder $query) use ($backtest) {
            return $query->whereRaw("{$backtest->custom_filter_five_value_one} {$backtest->custom_filter_five_operator} {$backtest->custom_filter_five_value_two}");
        });
    }
}
