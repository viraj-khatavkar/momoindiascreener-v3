<?php

use App\Models\BacktestNseInstrumentPrice;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

it('matches prices across batches without hydrating instrument models', function () {
    $date = '2026-12-02';
    $first = createBacktestPriceRow('FIRST', $date, ['series' => 'EQ', 'marketcap' => 5]);
    $attributes = $first->getAttributes();
    unset($attributes['id']);
    $rows = [];
    foreach (range(1, 500) as $i) {
        $rows[] = ['symbol' => "FILL{$i}"] + $attributes;
    }
    BacktestNseInstrumentPrice::query()->insert($rows);
    $last = createBacktestPriceRow('LAST', $date, ['series' => 'BE', 'marketcap' => 5]);
    Storage::put("uploads/{$date}/marketcap.csv", "Trade Date,Symbol,Series,Market Cap(Rs.)\n02 DEC 2026,FIRST,EQ,0\n02 DEC 2026,LAST,BE,NA\n02 DEC 2026,ABSENT,EQ,10000000\n");

    $retrieved = 'eloquent.retrieved: '.BacktestNseInstrumentPrice::class;
    Event::fake([$retrieved]);
    $this->artisan('backtest:import-marketcap', ['--date' => $date])
        ->expectsOutputToContain('2 price rows. 1 file rows had no matching price row.')
        ->assertSuccessful();
    Event::assertNotDispatched($retrieved);

    expect($first->fresh()->marketcap)->toBe(0)
        ->and($last->fresh()->marketcap)->toBeNull()
        ->and(BacktestNseInstrumentPrice::whereDate('date', $date)->where('marketcap', 5)->count())->toBe(500);
});

it('imports market cap in crores for the matching date symbol and series and can run again', function () {
    $price = createBacktestPriceRow('20MICRONS', '2024-03-01', ['series' => 'EQ', 'price_to_earnings' => 15]);
    $smallPrice = createBacktestPriceRow('SMALL', '2024-03-01', ['series' => 'SM']);
    $otherDate = createBacktestPriceRow('20MICRONS', '2024-02-29', ['series' => 'EQ', 'marketcap' => 8]);
    $otherSeries = createBacktestPriceRow('WRONGSERIES', '2024-03-01', ['series' => 'BE', 'marketcap' => 9]);

    Storage::put('uploads/2024-03-01/marketcap.csv', "\xEF\xBB\xBFTrade Date,Symbol,Series,Market Cap(Rs.)  \n01 MAR 2024, 20MICRONS , EQ , 5262981773.30 \n01 MAR 2024,SMALL,SM,1234567.89\n01 MAR 2024,WRONGSERIES,EQ,10000000\n01 MAR 2024,Total, ,388932321251789.44\n");

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->artisan('backtest:import-marketcap', ['--date' => '2024-03-01'])
            ->expectsOutputToContain('2 price rows. 1 file rows had no matching price row.')
            ->assertSuccessful();

        expect((int) $price->fresh()->marketcap)->toBe(526)
            ->and((int) $smallPrice->fresh()->marketcap)->toBe(0)
            ->and((float) $price->fresh()->price_to_earnings)->toBe(15.0)
            ->and((float) $otherDate->fresh()->marketcap)->toBe(8.0)
            ->and((float) $otherSeries->fresh()->marketcap)->toBe(9.0)
            ->and(BacktestNseInstrumentPrice::count())->toBe(4);
    }
});

it('imports REIT and InvIT market caps from the dated NSE file', function () {
    $date = '2026-10-30';
    $reit = createBacktestPriceRow('EMBASSY', $date, ['series' => 'RR', 't_percent' => 2]);
    $invit = createBacktestPriceRow('CUBEINVIT', $date, ['series' => 'IV']);
    $previous = createBacktestPriceRow('EMBASSY', '2026-10-29', ['series' => 'RR', 'marketcap' => 39000]);
    Storage::put("uploads/{$date}/marketcap.csv", "Trade Date,Symbol,Series,Market Cap(Rs.)\n30 OCT 2026,EMBASSY,RR,392655504100.30\n30 OCT 2026,CUBEINVIT,IV,202860449178.65\n30 OCT 2026,SEITINVIT,IV,39690000000.00\n30 OCT 2026,Total,,635205953278.95\n");

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->artisan('backtest:import-marketcap', ['--date' => $date])
            ->expectsOutputToContain('2 price rows. 1 file rows had no matching price row.')
            ->assertSuccessful();

        expect((int) $reit->fresh()->marketcap)->toBe(39266)
            ->and((int) $invit->fresh()->marketcap)->toBe(20286)
            ->and((int) $previous->fresh()->marketcap)->toBe(39000)
            ->and((float) $reit->fresh()->t_percent)->toBe(2.0)
            ->and(BacktestNseInstrumentPrice::count())->toBe(3);
    }
});

it('imports supplied trust PE values and keeps unavailable values null', function () {
    $date = '2026-10-30';
    $reit = createBacktestPriceRow('EMBASSY', $date, ['series' => 'RR']);
    $invit = createBacktestPriceRow('CUBEINVIT', $date, ['series' => 'IV']);
    $unavailable = createBacktestPriceRow('SEITINVIT', $date, ['series' => 'IV']);
    $absent = createBacktestPriceRow('BIRET', $date, ['series' => 'RR']);
    Storage::put("uploads/{$date}/price_to_earnings.csv", "SYMBOL,SYMBOL P/E,ADJUSTED P/E\nEMBASSY,21,20.75\nCUBEINVIT,18.25,NA\nSEITINVIT,NA,NA\n");

    $this->artisan('backtest:import-price-to-earnings', ['--date' => $date])->assertSuccessful();

    expect($reit->fresh()->price_to_earnings)->toBe('20.75')
        ->and($invit->fresh()->price_to_earnings)->toBe('18.25')
        ->and($unavailable->fresh()->price_to_earnings)->toBeNull()
        ->and($absent->fresh()->price_to_earnings)->toBeNull();
});

it('imports adjusted PE and uses standalone PE for missing values', function () {
    $price = createBacktestPriceRow('CIPLA', '2024-03-01', ['series' => 'EQ', 'marketcap' => 25]);
    $otherSeries = createBacktestPriceRow('OTHER', '2024-03-01', ['series' => 'BE']);
    $blank = createBacktestPriceRow('BLANK', '2024-03-01', ['price_to_earnings' => 8]);
    $missing = createBacktestPriceRow('MISSING', '2024-03-01', ['price_to_earnings' => 9]);
    $zero = createBacktestPriceRow('ZERO', '2024-03-01');
    $negative = createBacktestPriceRow('NEGATIVE', '2024-03-01');
    $otherDate = createBacktestPriceRow('CIPLA', '2024-02-29', ['price_to_earnings' => 10]);
    Storage::put('uploads/2024-03-01/price_to_earnings.csv', "\nSYMBOL,SYMBOL P/E,ADJUSTED P/E\n\nCIPLA  ,31.92  ,29.88\nOTHER,31.92,29.88\nBLANK,123,\nMISSING,20,-\nZERO,10,0\nNEGATIVE,1,-2.5\nUNKNOWN,1,2\n");

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->artisan('backtest:import-price-to-earnings', ['--date' => '2024-03-01'])
            ->assertSuccessful();

        expect((float) $price->fresh()->price_to_earnings)->toBe(29.88)
            ->and((float) $otherSeries->fresh()->price_to_earnings)->toBe(29.88)
            ->and((float) $price->fresh()->marketcap)->toBe(25.0)
            ->and((float) $blank->fresh()->price_to_earnings)->toBe(123.0)
            ->and((float) $missing->fresh()->price_to_earnings)->toBe(20.0)
            ->and((float) $zero->fresh()->price_to_earnings)->toBe(0.0)
            ->and((float) $negative->fresh()->price_to_earnings)->toBe(-2.5)
            ->and((float) $otherDate->fresh()->price_to_earnings)->toBe(10.0)
            ->and(BacktestNseInstrumentPrice::count())->toBe(7);
    }
});

it('uses the first storable PE from adjusted then standalone or saves null', function (string $adjusted, string $standalone, ?string $expected) {
    $price = createBacktestPriceRow('RIIL', '2026-08-03', ['price_to_earnings' => 12, 'marketcap' => 25]);
    $otherDate = createBacktestPriceRow('RIIL', '2026-07-31', ['price_to_earnings' => 15]);
    Storage::put('uploads/2026-08-03/price_to_earnings.csv', "SYMBOL,SYMBOL P/E,ADJUSTED P/E\nRIIL,\"{$standalone}\",\"{$adjusted}\"\n");

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->artisan('backtest:import-price-to-earnings', ['--date' => '2026-08-03'])
            ->expectsOutputToContain('1 price rows. 0 file rows had no matching price row.')
            ->assertSuccessful();

        expect($price->fresh()->price_to_earnings)->toBe($expected)
            ->and((int) $price->fresh()->marketcap)->toBe(25)
            ->and($otherDate->fresh()->price_to_earnings)->toBe('15.00');
    }
})->with([
    'adjusted has priority' => ['93.74', '86.88', '93.74'],
    'valid adjusted ignores invalid standalone' => ['93.74', 'Infinity', '93.74'],
    'zero adjusted has priority' => ['0', '92.44', '0.00'],
    'negative adjusted has priority' => ['-2.5', '92.44', '-2.50'],
    'infinite adjusted' => ['Infinity', '92.44', '92.44'],
    'negative infinite adjusted' => ['-Infinity', '92.44', '92.44'],
    'not a number adjusted' => ['NaN', '92.44', '92.44'],
    'invalid adjusted' => ['invalid', '92.44', '92.44'],
    'blank adjusted' => ['', '92.44', '92.44'],
    'missing adjusted' => ['N/A', '92.44', '92.44'],
    'adjusted exceeds column limit' => ['1000000', '92.44', '92.44'],
    'negative adjusted exceeds column limit' => ['-1000000', '92.44', '92.44'],
    'adjusted rounds beyond column limit' => ['999999.995', '92.44', '92.44'],
    'adjusted exceeds float limit' => ['1e309', '92.44', '92.44'],
    'standalone at column limit' => ['Infinity', '999999.99', '999999.99'],
    'standalone with commas and spaces' => ['Infinity', ' 1,234.567 ', '1234.57'],
    'zero standalone' => ['Infinity', '0', '0.00'],
    'negative standalone' => ['Infinity', '-2.5', '-2.50'],
    'both infinite' => ['Infinity', 'Infinity', null],
    'both missing' => ['-', 'NA', null],
    'blank standalone' => ['Infinity', '', null],
    'invalid standalone' => ['Infinity', 'invalid', null],
    'not a number standalone' => ['Infinity', 'NaN', null],
    'standalone exceeds column limit' => ['Infinity', '1000000', null],
    'standalone rounds beyond column limit' => ['Infinity', '999999.995', null],
    'standalone exceeds float limit' => ['Infinity', '1e309', null],
]);

it('imports PE when the standalone column is absent', function () {
    $price = createBacktestPriceRow('THERMAX', '2026-08-03', ['price_to_earnings' => 12]);
    $unavailable = createBacktestPriceRow('ZODIACLOTH', '2026-08-03', ['price_to_earnings' => 15]);
    Storage::put('uploads/2026-08-03/price_to_earnings.csv', "SYMBOL,ADJUSTED P/E\nTHERMAX,93.74\nZODIACLOTH,Infinity\n");

    $this->artisan('backtest:import-price-to-earnings', ['--date' => '2026-08-03'])
        ->assertSuccessful();

    expect($price->fresh()->price_to_earnings)->toBe('93.74')
        ->and($unavailable->fresh()->price_to_earnings)->toBeNull();
});

it('rounds raw market cap to whole crores', function (string $rawValue, int $expected) {
    $price = createBacktestPriceRow('EXAMPLE', '2024-03-01', ['series' => 'EQ']);
    Storage::put('uploads/2024-03-01/marketcap.csv', "Trade Date,Symbol,Series,Market Cap(Rs.)\n01 MAR 2024,EXAMPLE,EQ,\"{$rawValue}\"\n");

    $this->artisan('backtest:import-marketcap', ['--date' => '2024-03-01'])->assertSuccessful();

    expect((int) $price->fresh()->marketcap)->toBe($expected);
})->with([
    ['0', 0],
    ['1,00,00,000', 1],
    ['14999999.99', 1],
    ['15000000.00', 2],
    ['19921781943183.80', 1992178],
]);

it('requires a valid date', function (string $command, ?string $date) {
    $this->artisan($command, $date === null ? [] : ['--date' => $date])
        ->expectsOutputToContain('Please provide a valid date')
        ->assertFailed();
})->with(['backtest:import-marketcap', 'backtest:import-price-to-earnings'])
    ->with([null, '2024-02-30', '../2024-03-01']);

it('requires the uploaded file', function (string $command, string $filename) {
    $this->artisan($command, ['--date' => '2024-03-01'])
        ->expectsOutputToContain("Upload {$filename}.csv")
        ->assertFailed();
})->with([
    ['backtest:import-marketcap', 'marketcap'],
    ['backtest:import-price-to-earnings', 'price_to_earnings'],
]);

it('requires the instrument import first', function (string $command, string $filename) {
    Storage::put("uploads/2024-03-01/{$filename}.csv", 'data');

    $this->artisan($command, ['--date' => '2024-03-01'])
        ->expectsOutputToContain('Import instruments for 2024-03-01')
        ->assertFailed();
})->with([
    ['backtest:import-marketcap', 'marketcap'],
    ['backtest:import-price-to-earnings', 'price_to_earnings'],
]);

it('does not save partial imports when a file is invalid', function (string $filename, string $command, string $contents, string $error) {
    $price = createBacktestPriceRow('CIPLA', '2024-03-01', [
        'series' => 'EQ', 'marketcap' => 10, 'price_to_earnings' => 20,
    ]);
    Storage::put("uploads/2024-03-01/{$filename}.csv", $contents);

    $this->artisan($command, ['--date' => '2024-03-01'])
        ->expectsOutputToContain($error)
        ->assertFailed();

    expect((float) $price->fresh()->marketcap)->toBe(10.0)
        ->and((float) $price->fresh()->price_to_earnings)->toBe(20.0);
})->with([
    'wrong file' => ['marketcap', 'backtest:import-marketcap', "SYMBOL,ADJUSTED P/E\nCIPLA,25", 'Invalid marketcap.csv headers'],
    'wrong date' => ['marketcap', 'backtest:import-marketcap', "Trade Date,Symbol,Series,Market Cap(Rs.)\n01 MAR 2024,CIPLA,EQ,25000000\n29 FEB 2024,OTHER,EQ,10000000", 'does not match 2024-03-01'],
    'negative cap' => ['marketcap', 'backtest:import-marketcap', "Trade Date,Symbol,Series,Market Cap(Rs.)\n01 MAR 2024,CIPLA,EQ,-10000000", 'Invalid numeric value'],
    'invalid number' => ['marketcap', 'backtest:import-marketcap', "Trade Date,Symbol,Series,Market Cap(Rs.)\n01 MAR 2024,CIPLA,EQ,25000000\n01 MAR 2024,OTHER,EQ,invalid", 'Invalid numeric value'],
    'infinite cap' => ['marketcap', 'backtest:import-marketcap', "Trade Date,Symbol,Series,Market Cap(Rs.)\n01 MAR 2024,CIPLA,EQ,25000000\n01 MAR 2024,OTHER,EQ,Infinity", 'Invalid numeric value'],
    'empty file' => ['price_to_earnings', 'backtest:import-price-to-earnings', "\nSYMBOL,ADJUSTED P/E\n", 'No instrument data'],
    'no match' => ['price_to_earnings', 'backtest:import-price-to-earnings', "SYMBOL,ADJUSTED P/E\nUNKNOWN,25", 'No file rows match'],
    'short row' => ['price_to_earnings', 'backtest:import-price-to-earnings', "SYMBOL,ADJUSTED P/E\nCIPLA,25\nOTHER", 'Invalid column count'],
    'overflow' => ['marketcap', 'backtest:import-marketcap', "Trade Date,Symbol,Series,Market Cap(Rs.)\n01 MAR 2024,CIPLA,EQ,25000000\n01 MAR 2024,OTHER,EQ,1e30", 'exceeds the column limit'],
    'conflicting duplicate' => ['price_to_earnings', 'backtest:import-price-to-earnings', "SYMBOL,ADJUSTED P/E\nCIPLA,25\nCIPLA,26", 'Conflicting values'],
]);
