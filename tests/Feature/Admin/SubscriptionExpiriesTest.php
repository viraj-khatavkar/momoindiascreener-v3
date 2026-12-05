<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 00:15', 'Asia/Kolkata'));
});

it('restricts subscription expiries to verified admins', function () {
    $url = route('admin.subscription-expiries');

    $this->get($url)->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    $this->actingAs(User::factory()->unverified()->create(['is_admin' => true]))
        ->get($url)->assertRedirectToRoute('verification.notice');
});

it('shows current website end dates within fifteen days on either side of today in India', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $endedToday = User::factory()->create(['plan_ends_at' => '2026-12-05', 'is_paid' => true]);
    $oldest = User::factory()->create(['plan_ends_at' => '2026-11-20', 'is_paid' => false]);
    $tomorrow = User::factory()->create(['plan_ends_at' => '2026-12-06', 'is_paid' => true]);
    $latest = User::factory()->create(['plan_ends_at' => '2026-12-20', 'is_paid' => true]);

    User::factory()->create(['plan_ends_at' => '2026-11-19']);
    User::factory()->create(['plan_ends_at' => '2026-12-21', 'is_paid' => true]);
    User::factory()->create(['plan_ends_at' => '2026-12-10', 'is_paid' => false]);
    User::factory()->create(['plan_ends_at' => null, 'is_newsletter_paid' => true]);

    $this->actingAs($admin)->get(route('admin.subscription-expiries'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Admin/SubscriptionExpiries')
        ->where('today', '2026-12-05')
        ->has('recentlyEnded', 2)
        ->where('recentlyEnded.0.id', $endedToday->id)
        ->where('recentlyEnded.1.id', $oldest->id)
        ->has('endingSoon', 2)
        ->where('endingSoon.0.id', $tomorrow->id)
        ->where('endingSoon.0.email', $tomorrow->email)
        ->where('endingSoon.1.id', $latest->id)
        ->missing('endingSoon.0.remember_token'));
});

it('drops the old expiry as soon as a renewal extends the current term', function (string $endDate, string $group) {
    $admin = User::factory()->create(['is_admin' => true]);
    $member = User::factory()->create(['plan_ends_at' => $endDate, 'is_paid' => true]);
    $url = route('admin.subscription-expiries');

    $this->actingAs($admin)->get($url)->assertInertia(fn (Assert $page) => $page->where($group.'.0.id', $member->id));

    $member->update(['plan_ends_at' => '2027-12-05']);

    $this->get($url)->assertInertia(fn (Assert $page) => $page->has('recentlyEnded', 0)->has('endingSoon', 0));
})->with([
    'renewal after expiry' => ['2026-12-01', 'recentlyEnded'],
    'renewal before expiry' => ['2026-12-10', 'endingSoon'],
]);
