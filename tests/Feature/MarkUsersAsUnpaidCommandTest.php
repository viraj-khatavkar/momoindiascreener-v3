<?php

use App\Mail\SubscriptionExpired;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-03 00:15:00', 'Asia/Kolkata'));
});

it('expires a due website subscription once and preserves separately purchased newsletter access', function (string $endDate, ?string $newsletterOrderStatus, bool $keepsNewsletter) {
    $user = User::factory()->create(['is_paid' => true, 'is_newsletter_paid' => true, 'plan_ends_at' => $endDate]);
    Order::factory()->for($user)->paid()->create();
    if ($newsletterOrderStatus !== null) {
        Order::factory()->for($user)->newsletter()->create(['status' => $newsletterOrderStatus]);
    }

    $this->artisan('billing:mark-users-as-unpaid')->assertSuccessful();
    $this->artisan('billing:mark-users-as-unpaid')->assertSuccessful();

    $user->refresh();
    expect($user->is_paid)->toBeFalse()
        ->and($user->is_newsletter_paid)->toBe($keepsNewsletter)
        ->and($user->plan_ends_at)->toBe($endDate);
    Mail::assertQueued(SubscriptionExpired::class, 1);
    Mail::assertQueued(SubscriptionExpired::class, fn ($mail) => $mail->hasTo($user->email) && $mail->afterCommit);
})->with([
    'due today in India' => ['2026-12-03', null, false],
    'missed run, separate paid newsletter' => ['2026-11-20', 'paid', true],
    'missed run, pending newsletter' => ['2026-11-29', 'pending', false],
    'missed run, failed newsletter' => ['2026-12-01', 'failed', false],
]);

it('skips accounts without a paid website subscription due to expire', function (?string $endDate, bool $isPaid, bool $hasNewsletter) {
    $user = User::factory()->create(['is_paid' => $isPaid, 'is_newsletter_paid' => $hasNewsletter, 'plan_ends_at' => $endDate]);

    $this->artisan('billing:mark-users-as-unpaid')->assertSuccessful();

    $user->refresh();
    expect($user->is_paid)->toBe($isPaid)
        ->and($user->is_newsletter_paid)->toBe($hasNewsletter);
    Mail::assertNothingQueued();
})->with([
    'future expiry' => ['2026-12-04', true, true],
    'no expiry date' => [null, true, true],
    'already expired' => ['2026-12-01', false, false],
    'newsletter only' => ['2026-12-01', false, true],
]);

it('expires overdue accounts and keeps a subscription renewed before the catch-up run active', function () {
    $due = ['is_paid' => true, 'is_newsletter_paid' => true, 'plan_ends_at' => '2026-12-02'];
    $overdue = User::factory()->create($due);
    $renewed = User::factory()->create($due);
    $renewed->update(['plan_ends_at' => '2027-01-02']);

    $this->artisan('billing:mark-users-as-unpaid')->assertSuccessful();

    $renewed->refresh();
    expect($overdue->fresh()->is_paid)->toBeFalse()
        ->and($renewed->is_paid)->toBeTrue()
        ->and($renewed->is_newsletter_paid)->toBeTrue();
    Mail::assertQueued(SubscriptionExpired::class, 1);
    Mail::assertQueued(SubscriptionExpired::class, fn ($mail) => $mail->hasTo($overdue->email));
});
