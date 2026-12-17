<?php

namespace App\Http\Controllers;

use App\Actions\Backtest\WriteBacktestResultsCsvAction;
use App\Models\Backtest;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BacktestCsvController extends Controller
{
    public function results(Request $request, WriteBacktestResultsCsvAction $writer): StreamedResponse
    {
        $user = $request->user();

        return $this->download($user->getConnection(), 'backtest-results.csv', fn ($out) => $writer->execute($user, $out));
    }

    public function __invoke(Request $request, Backtest $backtest, string $type): StreamedResponse
    {
        if ($request->user()->cannot('view', $backtest)) {
            abort(404);
        }

        abort_unless(in_array($type, ['trades', 'nav']), 404);

        $filename = str($backtest->getAttribute('name'))->replace([' ', '/', '\\'], '_').'_'.$type.'.csv';

        return $this->download(
            $backtest->getConnection(),
            $filename,
            fn ($out) => $type === 'trades' ? $this->writeTrades($backtest, $out) : $this->writeNav($backtest, $out),
        );
    }

    private function download(Connection $connection, string $filename, Closure $write): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($connection, $write): void {
                if ($connection->getDriverName() === 'mysql' && $connection->transactionLevel() === 0) {
                    $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                }

                $out = fopen('php://output', 'w');
                try {
                    $connection->transaction(fn () => $write($out));
                } finally {
                    fclose($out);
                }
            },
            $filename,
            ['Content-Type' => 'text/csv', 'X-Accel-Buffering' => 'no'],
        );
    }

    /** @param resource $out */
    protected function writeTrades(Backtest $backtest, $out): void
    {
        fputcsv($out, [
            'date', 'symbol', 'name', 'type', 'reason', 'quantity', 'raw_price', 'adjusted_price',
            'gross_amount', 'brokerage', 'stt', 'transaction_charges', 'sebi_charges', 'gst', 'stamp_charges',
            'total_charges', 'net_amount', 'realized_pnl', 'realized_pnl_pct',
        ], escape: '');

        foreach ($backtest->trades()->orderBy('date')->orderBy('id')->lazy() as $trade) {
            fputcsv($out, [
                $trade->date->format('Y-m-d'),
                $trade->symbol,
                $trade->name,
                $trade->trade_type,
                $trade->reason,
                $trade->quantity,
                $trade->raw_price,
                $trade->price,
                $trade->gross_amount,
                $trade->brokerage,
                $trade->stt,
                $trade->transaction_charges,
                $trade->sebi_charges,
                $trade->gst,
                $trade->stamp_charges,
                $trade->total_charges,
                $trade->net_amount,
                $trade->realized_pnl,
                $trade->realized_pnl_pct,
            ], escape: '');
        }
    }

    /** @param resource $out */
    protected function writeNav(Backtest $backtest, $out): void
    {
        fputcsv($out, ['date', 'nav', 'portfolio_value', 'cash', 'total_value', 'holdings_count'], escape: '');

        foreach ($backtest->dailySnapshots()->orderBy('date')->lazy() as $snapshot) {
            fputcsv($out, [
                $snapshot->date->format('Y-m-d'),
                $snapshot->nav,
                $snapshot->portfolio_value,
                $snapshot->cash,
                $snapshot->total_value,
                $snapshot->holdings_count,
            ], escape: '');
        }
    }
}
