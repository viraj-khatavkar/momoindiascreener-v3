<?php

namespace App\Models;

use App\Enums\ApplyFiltersOnOptionEnum;
use App\Enums\BacktestCashCallEnum;
use App\Enums\BacktestCashCallSourceEnum;
use App\Enums\BacktestRebalanceFrequencyEnum;
use App\Enums\BacktestStatusEnum;
use App\Enums\BacktestStopLossProceedsEnum;
use App\Enums\BacktestWeightageEnum;
use App\Enums\NseIndexEnum;
use Database\Factories\BacktestFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Backtest extends Model
{
    /** @use HasFactory<BacktestFactory> */
    use HasFactory;

    protected $attributes = [
        'max_stock_weight' => null,
        'end_date' => null,
        'apply_worst_rank_held' => true,
        'filter_scopes' => null,
        'liquidity_top_percent' => null,
        'liquidity_floor' => null,
        'is_public' => false,
        'rebalance_month' => null,
        'unique_etf_per_index' => false,
        'apply_marketcap' => false,
        'cash_call_source' => BacktestCashCallSourceEnum::Index->value,
        'cash_call_backtest_id' => null,
        'cash_call_gold_dma_period' => 50,
        'apply_stop_loss' => false,
        'stop_loss_percentage' => 10,
        'trail_stop_loss' => false,
        'stop_loss_proceeds' => BacktestStopLossProceedsEnum::WaitForRebalance->value,
    ];

    protected function casts(): array
    {
        return [
            'max_stock_weight' => 'decimal:2',
            'end_date' => 'date:Y-m-d',
            'apply_worst_rank_held' => 'boolean',
            'filter_scopes' => 'array',
            'liquidity_top_percent' => 'integer',
            'liquidity_floor' => 'integer',
            'is_public' => 'boolean',
            'unique_etf_per_index' => 'boolean',
            'apply_marketcap' => 'boolean',
            'status' => BacktestStatusEnum::class,
            'rebalance_frequency' => BacktestRebalanceFrequencyEnum::class,
            'rebalance_month' => 'integer',
            'weightage' => BacktestWeightageEnum::class,
            'cash_call' => BacktestCashCallEnum::class,
            'cash_call_source' => BacktestCashCallSourceEnum::class,
            'cash_call_backtest_id' => 'integer',
            'cash_call_gold_dma_period' => 'integer',
            'index' => NseIndexEnum::class,
            'apply_filters_on' => ApplyFiltersOnOptionEnum::class,
            'apply_hold_above_dma' => 'boolean',
            'execute_next_trading_day' => 'boolean',
            'skip_circuit_trades' => 'boolean',
            'exit_before_demerger' => 'boolean',
            'exit_on_be_series' => 'boolean',
            'apply_stop_loss' => 'boolean',
            'stop_loss_percentage' => 'decimal:2',
            'trail_stop_loss' => 'boolean',
            'stop_loss_proceeds' => BacktestStopLossProceedsEnum::class,
            'apply_ma' => 'boolean',
            'above_ma_200' => 'boolean',
            'above_ma_100' => 'boolean',
            'above_ma_50' => 'boolean',
            'above_ma_20' => 'boolean',
            'below_ma_200' => 'boolean',
            'below_ma_100' => 'boolean',
            'below_ma_50' => 'boolean',
            'below_ma_20' => 'boolean',
            'apply_ema' => 'boolean',
            'above_ema_200' => 'boolean',
            'above_ema_100' => 'boolean',
            'above_ema_50' => 'boolean',
            'above_ema_20' => 'boolean',
            'below_ema_200' => 'boolean',
            'below_ema_100' => 'boolean',
            'below_ema_50' => 'boolean',
            'below_ema_20' => 'boolean',
            'apply_pe' => 'boolean',
            'series_eq' => 'boolean',
            'series_be' => 'boolean',
            'apply_factor_two' => 'boolean',
            'apply_factor_three' => 'boolean',
            'apply_custom_filter_one' => 'boolean',
            'apply_custom_filter_two' => 'boolean',
            'apply_custom_filter_three' => 'boolean',
            'apply_custom_filter_four' => 'boolean',
            'apply_custom_filter_five' => 'boolean',
            'start_date' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'settings_changed_at' => 'datetime',
            'cash_return_rate' => 'decimal:2',
            'brokerage_rate' => 'decimal:5',
            'stt_rate' => 'decimal:5',
            'transaction_charges_rate' => 'decimal:5',
            'sebi_charges_rate' => 'decimal:5',
            'gst_rate' => 'decimal:5',
            'stamp_charges_rate' => 'decimal:5',
            'initial_capital' => 'decimal:2',
            'minimum_return_one_year' => 'decimal:2',
            'ignore_above_beta' => 'decimal:2',
        ];
    }

    #[Scope]
    protected function publiclyVisible(Builder $query): void
    {
        $query->where('is_public', true)
            ->where('status', BacktestStatusEnum::Completed);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function usesBacktestNav(): bool
    {
        return $this->cash_call->usesIndexDma()
            && $this->cash_call_source === BacktestCashCallSourceEnum::Backtest;
    }

    public function throughDate(?string $limit = null): ?string
    {
        $end = $this->end_date?->toDateString();

        return $end !== null && ($limit === null || $end < $limit) ? $end : $limit;
    }

    public function cashCallBacktest(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cash_call_backtest_id');
    }

    public function cashCallDependents(): HasMany
    {
        return $this->hasMany(self::class, 'cash_call_backtest_id');
    }

    public function trades(): HasMany
    {
        return $this->hasMany(BacktestTrade::class);
    }

    public function dailySnapshots(): HasMany
    {
        return $this->hasMany(BacktestDailySnapshot::class);
    }

    public function summaryMetrics(): HasOne
    {
        return $this->hasOne(BacktestSummaryMetric::class);
    }
}
