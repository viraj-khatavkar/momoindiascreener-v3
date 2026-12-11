<?php

use App\Actions\Backtest\CalculateBacktestMetricsAction;
use App\Enums\BacktestStatusEnum;
use App\Models\Backtest;
use App\Models\Screen;
use App\Models\User;

beforeEach(function () {
    $publicOwner = User::factory()->create(['is_paid' => true]);
    foreach (Screen::PUBLIC_SCREENS as $screenId) {
        Screen::factory()->create(['id' => $screenId, 'user_id' => $publicOwner->id, 'name' => 'Example Screen '.$screenId]);
    }
    $this->member = User::factory()->create(['is_paid' => true]);
    $this->personalScreen = Screen::factory()->create(['user_id' => $this->member->id, 'name' => 'My momentum screen']);
    Screen::factory()->create(['user_id' => $this->member->id, 'name' => 'My second screen']);
    $this->publicBacktest = Backtest::factory()->create([
        'user_id' => $publicOwner->id, 'name' => 'Example momentum strategy', 'status' => BacktestStatusEnum::Completed,
        'is_public' => true,
    ]);
    $this->personalBacktest = Backtest::factory()->create([
        'user_id' => $this->member->id, 'name' => 'My completed strategy', 'status' => BacktestStatusEnum::Completed,
    ]);
    foreach ([$this->publicBacktest, $this->personalBacktest] as $backtest) {
        foreach (['2024-01-08' => 100, '2024-01-09' => 98, '2024-01-10' => 105] as $date => $nav) {
            $backtest->dailySnapshots()->create([
                'date' => $date, 'nav' => $nav, 'portfolio_value' => 0, 'cash' => $nav * 50000,
                'total_value' => $nav * 50000, 'holdings_count' => 0,
            ]);
        }
        app(CalculateBacktestMetricsAction::class)->execute($backtest);
        $backtest->summaryMetrics()->update(['cagr' => 0.184, 'max_drawdown' => -0.224]);
    }
    Backtest::factory()->create(['user_id' => $this->member->id, 'name' => 'My running strategy', 'status' => BacktestStatusEnum::Running, 'progress' => 42]);
    Backtest::factory()->create(['user_id' => $this->member->id, 'name' => 'My failed strategy', 'status' => BacktestStatusEnum::Failed]);
    createScreenResultRow('ALPHA', 'Alpha Industries', '2026-07-31');
});

it('shows example lists to guests and uses the same screen cards on both pages', function (int $width, int $height) {
    $page = visit('/')->resize($width, $height)
        ->assertSee('Example screens')->assertSee('Example backtests')->assertSee('Example momentum strategy')
        ->assertSee('18.40%')->assertSee('-22.40%')->assertDontSee('My momentum screen')->assertDontSee('My completed strategy')
        ->assertNoJavaScriptErrors();

    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $cardClass = $page->script('document.querySelector("a[aria-label=\"Open Example Screen 1\"]").closest("article").className');
    $page->click('View all screens')->assertPathIs('/screens')->assertSee('Example Screens');
    expect($page->script('document.querySelector("a[aria-label=\"Open Example Screen 1\"]").closest("article").className'))->toBe($cardClass);
    $page->click('a[aria-label="Open Example Screen 1"]')->assertPathIs('/screens/1')->assertNoJavaScriptErrors();
})->with(['desktop' => [1440, 1000], 'mobile' => [390, 844]]);

it('shows only the signed in users lists with working edit links', function (int $width, int $height) {
    $page = loginAs($this->member->email)->resize($width, $height)
        ->assertSee('Your workspace')->assertSee('Your screens')->assertSee('Your backtests')
        ->assertSee('My completed strategy')->assertSee('My running strategy')->assertSee('My failed strategy')->assertSee('42% complete')
        ->assertDontSee('Example screens')->assertDontSee('Example momentum strategy')->assertNoJavaScriptErrors();

    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $cardClass = $page->script('document.querySelector("a[aria-label=\"Edit My momentum screen\"]").closest("article").className');
    $page->click('View all screens')->assertPathIs('/screens');
    expect($page->script('document.querySelector("a[aria-label=\"Edit My momentum screen\"]").closest("article").className'))->toBe($cardClass);
    $page->click('a[aria-label="Edit My momentum screen"]')->assertPathIs('/screens/'.$this->personalScreen->id.'/edit')->assertNoJavaScriptErrors();
})->with(['desktop' => [1440, 1000], 'mobile' => [390, 844]]);

it('opens example results without showing settings or write actions', function () {
    $page = visit('/')->click('a[aria-label="Open Example momentum strategy"]')
        ->assertPathIs('/public-backtests/'.$this->publicBacktest->id)
        ->assertSee('Example backtest')->assertSee('Strategy Rules')->assertSee('CAGR')
        ->assertDontSee('Run Backtest')->assertDontSee('Duplicate')->assertDontSee('Edit settings')->assertDontSee('Export CSV')
        ->assertNoJavaScriptErrors();

    visit('/public-backtests/'.$this->publicBacktest->id.'?tab=settings')
        ->assertSee('Strategy Rules')->assertDontSee('Save Settings')->assertDontSee('Run Backtest')->assertNoJavaScriptErrors();
});

it('shows useful empty states for a new account', function () {
    $user = User::factory()->create(['is_paid' => true]);
    loginAs($user->email)->assertSee('No screens yet')->assertSee('No backtests yet')
        ->assertDontSee('Example momentum strategy')->click('Create screen')->assertPathIs('/screens/create')->assertNoJavaScriptErrors();
});

it('shows an unpaid users saved list and explains the access requirement', function () {
    $this->member->update(['is_paid' => false]);
    $page = loginAs($this->member->email)->assertSee('My completed strategy')->assertSee('Your screens')
        ->assertSee('Paid access is needed to open or run your backtests.')->assertSee('View plans')
        ->assertDontSee('Create backtest')->assertDontSee('Create screen')
        ->assertPresent('a[aria-label="View plans to open My momentum screen"][href="/pricing"]')->assertNoJavaScriptErrors();

    expect($page->script('document.querySelector("a[aria-label=\"View plans to open My completed strategy\"]").getAttribute("href")'))->toBe('/pricing');
    $page->click('View all screens')->assertPathIs('/screens')->assertSee('My momentum screen')
        ->assertNotPresent('a[href="/screens/create"]')->assertDontSee('Edit Rules')
        ->assertPresent('a[aria-label="View plans to open My momentum screen"][href="/pricing"]')
        ->click('a[aria-label="Open Example Screen 1"]')->assertPathIs('/screens/1')->assertSee('ALPHA')
        ->click('View all rules')->assertQueryStringHas('tab', 'rules')->assertDontSee('Save and Apply')
        ->assertNoJavaScriptErrors();
});

it('opens the holiday surprise on request and remembers when it is hidden', function (int $width, string $expectedPosition, string $motion) {
    $page = visit('/about', ['reducedMotion' => $motion])->resize($width, 900)->assertVisible('header .brand-logo');
    $christmas = "Date.now = () => Date.parse('2026-12-25T12:00:00+05:30'); window.dispatchEvent(new Event('pageshow'));";
    $page->script($christmas);
    $page->click('header a[href="/"]')->assertPathIs('/')->assertVisible('.holiday-snow .flake >> nth=0');

    $trigger = 'button[aria-label="Open holiday surprise"]';
    $restore = 'button[aria-label="Show holiday effects"]';
    $position = "getComputedStyle(document.querySelector('button[aria-label=\"Open holiday surprise\"]').parentElement).position";
    expect($page->script($position))->toBe($expectedPosition);
    $page->assertNotPresent('.holiday-flurry')->assertNotPresent('.holiday-scene')->assertNotPresent('.holiday-greeting')
        ->click($trigger)->assertVisible('.holiday-scene');
    if ($motion === 'reduce') {
        $page->assertNotPresent('.holiday-flurry')->assertVisible('.holiday-scene[data-phase="settled"]')
            ->assertDontSee('Skip animation');
    } else {
        $page->assertVisible('.holiday-flurry')->assertNotPresent('.holiday-greeting')
            ->assertVisible('.holiday-scene[data-phase="building"]')->assertNotPresent('.holiday-greeting');
        expect($page->script("document.querySelector('.holiday-flurry').clientHeight === window.innerHeight"))->toBeTrue();
        expect($page->script("Array.from(document.querySelectorAll('.snow-particle')).some(flake => Number(getComputedStyle(flake).opacity) > 0.1)"))->toBeTrue();
        $page->assertVisible('.holiday-scene[data-phase="hat-tip"]')->assertNotPresent('.holiday-greeting');
    }
    $page->assertVisible('.holiday-scene[data-phase="settled"]')->assertSee('Happy holidays!')->assertSee('From Viraj at momoindiascreener');
    $page->keys('button[aria-label="Close holiday surprise"]', 'Escape')
        ->assertNotPresent('.holiday-scene')->assertNotPresent('.holiday-flurry');

    $page->click('View all screens')->assertPathIs('/screens');
    expect($page->script($position))->toBe('static');
    $page->click('header a[href="/"]')->assertPathIs('/')->assertNotPresent('.holiday-snow')
        ->click($trigger)->press('Hide for the season')
        ->assertVisible($restore)->assertNotPresent('.snow-cap')->assertNotPresent('.holiday-flurry');

    $page->refresh()->assertVisible('header .brand-logo');
    $page->script($christmas);
    $page->assertVisible($restore)->assertNotPresent($trigger)->assertNotPresent('.holiday-snow')
        ->click($restore)->assertVisible('header .snow-cap')->assertNotPresent('.holiday-scene')->assertNoJavaScriptErrors();
    expect($page->script($position))->toBe($expectedPosition);
    $page->click('button[aria-label="Hide holiday effects for the season"]')->assertVisible($restore)->assertNotPresent('.holiday-scene');
})->with([
    'desktop' => [1440, 'fixed', 'no-preference'],
    'phone' => [390, 'static', 'no-preference'],
    'phone with reduced motion' => [390, 'static', 'reduce'],
]);

it('keeps the holiday greeting open until dismissed and lets the visitor replay or skip the animation', function () {
    $page = visit('/')->assertVisible('header .brand-logo');
    $page->script("Date.now = () => Date.parse('2026-12-25T12:00:00+05:30'); window.dispatchEvent(new Event('pageshow'));");
    $trigger = 'button[aria-label="Open holiday surprise"]';
    $page->click($trigger)->assertVisible('.holiday-flurry')->assertNotPresent('.holiday-greeting')
        ->assertVisible('.holiday-scene[data-phase="building"]')->assertVisible('.holiday-scene[data-phase="hat-tip"]')
        ->assertSee('Happy holidays!')->assertVisible('.quiet-flurry')
        ->wait(8)->assertSee('From Viraj at momoindiascreener')->press('Back to site')->assertNotPresent('.holiday-scene')
        ->click($trigger)->assertVisible('.holiday-flurry')->assertNotPresent('.holiday-greeting')
        ->press('Skip animation')->assertSee('Happy holidays!')->assertNotPresent('.holiday-flurry')->press('Hide for the season')
        ->assertNotPresent('.holiday-flurry')->assertNotPresent($trigger)->assertNoJavaScriptErrors();
});

it('shows the holiday theme only during the one-off India time window and expires an open tree', function () {
    $page = visit('/')->withTimezone('America/Los_Angeles')->resize(1280, 900)->assertVisible('header .brand-logo');
    $trigger = 'button[aria-label="Open holiday surprise"]';
    $page->script("Date.now = () => Date.parse('2026-12-08T18:29:59.999Z'); window.dispatchEvent(new Event('pageshow'));");
    $page->assertNotPresent($trigger)->assertNotPresent('.snow-cap');
    $page->script("Date.now = () => Date.parse('2026-12-08T18:30:00Z'); window.dispatchEvent(new Event('pageshow'));");
    $page->assertVisible($trigger)->assertVisible('header .snow-cap')->click($trigger)
        ->assertVisible('.holiday-scene')->assertNotPresent('.holiday-greeting');

    $page->script(<<<'JS'
        (() => {
            const start = performance.now();
            Date.now = () => Date.parse('2027-01-02T18:29:59.500Z') + (performance.now() - start);
            window.dispatchEvent(new Event('pageshow'));
        })()
    JS);
    $page->assertNotPresent('.snow-cap')->assertNotPresent($trigger)->assertNotPresent('.holiday-scene')->assertNotPresent('.holiday-flurry');
    $page->script("Date.now = () => Date.parse('2027-12-25T12:00:00+05:30'); window.dispatchEvent(new Event('pageshow'));");
    $page->assertNotPresent($trigger)->assertNotPresent('.snow-cap')->assertNoJavaScriptErrors();
});
