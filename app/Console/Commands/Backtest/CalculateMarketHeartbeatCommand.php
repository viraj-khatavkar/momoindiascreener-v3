<?php

namespace App\Console\Commands\Backtest;

use App\Actions\Backtest\CalculateMarketHeartbeatAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CalculateMarketHeartbeatCommand extends Command
{
    protected $signature = 'backtest:calculate-market-heartbeat {--date=} {--index= : Calculate only the selected index}';

    protected $description = 'Calculate market breadth from the stored index membership and available metrics for a date';

    public function handle(CalculateMarketHeartbeatAction $calculateHeartbeat): int
    {
        $date = $this->option('date');

        if ($date === null) {
            $this->error('Please provide a date');

            return self::FAILURE;
        }

        if (Validator::make(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->fails()) {
            $this->error('Please provide a valid date in YYYY-MM-DD format.');

            return self::FAILURE;
        }

        $indices = [
            'nifty-50',
            'nifty-next-50',
            'nifty-100',
            'nifty-200',
            'nifty-midcap-100',
            'nifty-midcap-150',
            'nifty-500',
            'nifty-total-market',
            'nifty-smallcap-250',
            'nifty-microcap-250',
            'nifty-largemidcap-250',
            'nifty-midsmallcap-400',
            'nifty-allcap',
            'nifty-fno',
        ];
        if ($this->option('index') !== null) {
            if (! in_array($this->option('index'), $indices, true)) {
                $this->error('Unknown market heartbeat index.');

                return self::FAILURE;
            }
            $indices = [$this->option('index')];
        }
        $calculateHeartbeat->execute($date, $indices);

        return self::SUCCESS;
    }
}
