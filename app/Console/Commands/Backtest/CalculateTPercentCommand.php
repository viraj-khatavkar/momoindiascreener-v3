<?php

namespace App\Console\Commands\Backtest;

use App\Models\BacktestNseInstrumentPrice;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CalculateTPercentCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backtest:calculate-t-percent {--date=} {--symbol=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Calculate daily returns from the latest prior adjusted close';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Calculating t_percent for NSE instruments...');
        $date = $this->option('date');
        $symbol = $this->option('symbol');

        if (is_null($date)) {
            $this->error('Please provide a date');

            return Command::FAILURE;
        }

        $prices = BacktestNseInstrumentPrice::query()
            ->select('id', 'close_adjusted')
            ->where('date', $date)
            ->when($symbol !== null, fn (Builder $query): Builder => $query->where('symbol', $symbol));
        $previousClose = BacktestNseInstrumentPrice::query()
            ->from($prices->getModel()->getTable(), 'previous')
            ->select('previous.close_adjusted')
            ->whereColumn('previous.symbol', $prices->qualifyColumn('symbol'))
            ->where('previous.date', '<', $date)
            // Match the (symbol, date) index so MySQL can stop at the latest quote.
            ->orderByDesc('previous.symbol')
            ->orderByDesc('previous.date')
            ->limit(1);
        $prices->addSelect(['previous_close' => $previousClose]);

        DB::transaction(function () use ($prices): void {
            foreach ($prices->lazyById(500) as $price) {
                $dailyReturn = $price->previous_close === null ? 0 : $price->close_adjusted / $price->previous_close - 1;

                $price->t_percent = $dailyReturn * 100;
                $price->t_percent_raw = $dailyReturn;
                $price->save();
            }
        });

        return Command::SUCCESS;
    }
}
