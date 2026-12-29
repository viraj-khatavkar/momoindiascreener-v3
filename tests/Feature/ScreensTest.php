<?php

use App\Enums\AdminProcessRunStatusEnum;
use App\Models\AdminProcessRun;
use App\Models\Screen;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('keeps public and saved screens and CSVs on the last completed session until publication', function (bool $historical) {
    $screen = Screen::factory()->create([
        'id' => Screen::PUBLIC_SCREENS[0],
        'apply_historical_date' => $historical,
        'historical_date' => '2026-08-03',
    ]);
    createScreenResultRow('READY', 'Ready', '2026-07-31');
    createScreenResultRow('NEW', 'New', '2026-08-03');
    if ($historical) {
        createScreenResultRow('LATER', 'Later', '2026-08-04');
    }
    $run = AdminProcessRun::factory()->create(['process_date' => '2026-08-03', 'status' => AdminProcessRunStatusEnum::InProgress]);
    $url = '/screens/'.$screen->id;

    $this->get($url)->assertSuccessful()->assertInertia(fn (Assert $page) => $page
        ->has('results', 1)->where('results.0.symbol', 'READY'));
    $this->actingAs($screen->user)->get($url.'/edit')->assertSuccessful()->assertInertia(fn (Assert $page) => $page
        ->has('results', 1)->where('results.0.symbol', 'READY'));
    expect($this->get($url.'/csv')->assertSuccessful()->streamedContent())->toContain('READY')->not->toContain('NEW', 'LATER');

    $run->update(['status' => AdminProcessRunStatusEnum::Completed]);

    $this->get($url.'/edit')->assertInertia(fn (Assert $page) => $page->has('results', 1)->where('results.0.symbol', 'NEW'));
    expect($this->get($url.'/csv')->assertSuccessful()->streamedContent())->toContain('NEW')->not->toContain('READY', 'LATER');
})->with(['latest' => false, 'historical' => true]);

it('returns empty results and a header-only CSV when no completed screen date is available', function () {
    $screen = Screen::factory()->create();
    createScreenResultRow('UNFINISHED', 'Unfinished', '2026-08-03');
    AdminProcessRun::factory()->create(['process_date' => '2026-08-03', 'status' => AdminProcessRunStatusEnum::Failed]);
    $url = '/screens/'.$screen->id;

    $this->actingAs($screen->user)->get($url.'/edit')->assertSuccessful()->assertInertia(fn (Assert $page) => $page
        ->has('results', 0)->has('valuationFilterWarnings', 1));
    $csv = $this->get($url.'/csv')->assertSuccessful()->streamedContent();
    expect(trim($csv))->toContain('name,symbol,series,date')->not->toContain('UNFINISHED', "\n");
});

it('offers saves and applies six and three month Sharpe sorting for all screen factors', function () {
    $screen = Screen::factory()->create();
    $factor = 'average_sharpe_return_six_three_months';
    createScreenResultRow('ALPHA', 'Alpha Industries', '2026-07-31', ['sharpe_return_one_year' => 99, $factor => 10]);
    createScreenResultRow('BETA', 'Beta Corp', '2026-07-31', ['sharpe_return_one_year' => 1, $factor => 20]);
    createScreenResultRow('MISSING', 'Missing Factor', '2026-07-31', [$factor => null]);

    $this->actingAs($screen->user)->put('/screens/'.$screen->id, array_replace($screen->toArray(), [
        'sort_by' => $factor,
        'apply_factor_two' => true, 'factor_two_sort_by' => $factor, 'factor_two_sort_direction' => 'desc',
        'apply_factor_three' => true, 'factor_three_sort_by' => $factor, 'factor_three_sort_direction' => 'desc',
    ]))->assertSessionHasNoErrors()->assertRedirect('/screens/'.$screen->id.'/edit');

    $screen->refresh();
    expect($screen->sort_by)->toBe($factor)
        ->and($screen->factor_two_sort_by)->toBe($factor)
        ->and($screen->factor_three_sort_by)->toBe($factor);

    $this->get('/screens/'.$screen->id.'/edit')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sortByOptions', fn (mixed $options): bool => collect($options)->contains('id', $factor))
            ->has('results', 2)
            ->where('results.0.symbol', 'BETA')
            ->where('results.0.factor_one_rank', 1)
            ->where('results.0.factor_two_rank', 1)
            ->where('results.0.factor_three_rank', 1)
            ->where('results.1.symbol', 'ALPHA'));
});

it('shows screen results ordered by the sort factor on the edit page', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $screen = Screen::factory()->create(['user_id' => $user->id]);

    createScreenResultRow('ALPHA', 'Alpha Industries', '2026-07-31', ['sharpe_return_one_year' => 12.5]);
    createScreenResultRow('BETA', 'Beta Corp', '2026-07-31', ['sharpe_return_one_year' => 99.9]);

    $this->actingAs($user)
        ->get('/screens/'.$screen->id.'/edit')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Screens/Edit')
            ->has('results', 2)
            ->where('results.0.symbol', 'BETA')
            ->where('results.1.symbol', 'ALPHA')
            ->has('columns', 8)
            ->where('columns.0.name', 'close_adjusted')
            ->has('availableColumns', 9)
            ->where('availableColumns.0.name', 'Price & Liquidity')
            ->where('availableColumns.0.columns.0.id', 'close_adjusted')
            ->where('availableColumns.0.columns.0.name', 'Last Close'));
});

it('excludes stocks that fail the screen filters', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $screen = Screen::factory()->create(['user_id' => $user->id]);

    createScreenResultRow('GOOD', 'Good Stock', '2026-07-31');
    createScreenResultRow('LOWVOL', 'Low Volume Stock', '2026-07-31', ['median_volume_one_year' => 100]);

    $this->actingAs($user)
        ->get('/screens/'.$screen->id.'/edit')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('results', 1)
            ->where('results.0.symbol', 'GOOD'));
});

it('returns empty results when no stock passes the filters', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $screen = Screen::factory()->create(['user_id' => $user->id]);

    createScreenResultRow('LOWVOL', 'Low Volume Stock', '2026-07-31', ['median_volume_one_year' => 100]);

    $this->actingAs($user)
        ->get('/screens/'.$screen->id.'/edit')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->has('results', 0));
});

it('orders results by combined rank and includes factor ranks for multi-factor screens', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $screen = Screen::factory()->create([
        'user_id' => $user->id,
        'apply_factor_two' => true,
    ]);

    // Factor one: sharpe desc — ALPHA #1, BETA #2, GAMMA #3.
    // Factor two (factory default): volatility asc — BETA #1, GAMMA #2, ALPHA #3.
    // Combined: BETA 3, ALPHA 4, GAMMA 5.
    createScreenResultRow('ALPHA', 'Alpha Industries', '2026-07-31', [
        'sharpe_return_one_year' => 99,
        'volatility_one_year' => 0.9,
    ]);
    createScreenResultRow('BETA', 'Beta Corp', '2026-07-31', [
        'sharpe_return_one_year' => 50,
        'volatility_one_year' => 0.01,
    ]);
    createScreenResultRow('GAMMA', 'Gamma Ltd', '2026-07-31', [
        'sharpe_return_one_year' => 10,
        'volatility_one_year' => 0.02,
    ]);

    $this->actingAs($user)
        ->get('/screens/'.$screen->id.'/edit')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('results', 3)
            ->where('results.0.symbol', 'BETA')
            ->where('results.0.factor_one_rank', 2)
            ->where('results.0.factor_two_rank', 1)
            ->where('results.1.symbol', 'ALPHA')
            ->where('results.1.factor_one_rank', 1)
            ->where('results.1.factor_two_rank', 3)
            ->where('results.2.symbol', 'GAMMA'));
});

it('blocks editing screens the user does not own', function () {
    $user = User::factory()->create(['is_paid' => true]);
    $screen = Screen::factory()->create();

    $this->actingAs($user)
        ->get('/screens/'.$screen->id.'/edit')
        ->assertNotFound();
});

it('exports column headers when no stocks match the filters', function () {
    $screen = Screen::factory()->create(['name' => 'Empty Screen', 'series_eq' => false, 'series_be' => false]);
    createScreenResultRow('EXCLUDED', 'Excluded Stock', '2026-07-31');

    $response = $this->actingAs($screen->user)->get('/screens/'.$screen->id.'/csv');

    $response->assertSuccessful()->assertDownload('Empty_Screen.csv');

    $lines = preg_split('/\r\n|\n|\r/', trim($response->streamedContent()));
    $columns = str_getcsv(ltrim($lines[0], "\xEF\xBB\xBF"), escape: '');

    expect($lines)->toHaveCount(1)
        ->and(array_slice($columns, 0, 4))->toBe(['name', 'symbol', 'series', 'date'])
        ->and($columns)->toContain('marketcap', 'close_raw', 'ma_200', 'is_etf');
});

it('exports only matching stocks in the saved ranking order', function (string $name, string $filename) {
    $screen = Screen::factory()->create(['name' => $name, 'apply_pe' => true, 'price_to_earnings_to' => 20]);
    createScreenResultRow('ALPHA', 'Alpha Industries', '2026-07-31', ['sharpe_return_one_year' => 10, 'price_to_earnings' => 15]);
    createScreenResultRow('BETA', 'Beta Corp', '2026-07-31', ['sharpe_return_one_year' => 20, 'price_to_earnings' => 15]);
    createScreenResultRow('HIGHPE', 'High PE', '2026-07-31', ['price_to_earnings' => 80]);

    $response = $this->actingAs($screen->user)->get('/screens/'.$screen->id.'/csv');
    $response->assertSuccessful()->assertDownload($filename);

    $lines = preg_split('/\r\n|\n|\r/', trim($response->streamedContent()));
    $header = str_getcsv(ltrim($lines[0], "\xEF\xBB\xBF"), escape: '');
    $first = str_getcsv($lines[1], escape: '');
    $second = str_getcsv($lines[2], escape: '');

    expect($lines)->toHaveCount(3)
        ->and($first)->toHaveCount(count($header))
        ->and($second)->toHaveCount(count($header))
        ->and($first[1])->toBe('BETA')
        ->and($second[1])->toBe('ALPHA');
})->with([
    'ordinary name' => ['My Screen', 'My_Screen.csv'],
    'forward slash' => ['30B/50W N-TMC', '30B_50W_N-TMC.csv'],
    'backslash' => ['30B\\50W N-TMC', '30B_50W_N-TMC.csv'],
]);
