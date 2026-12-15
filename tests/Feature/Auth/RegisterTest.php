<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

it('shows the register page', function () {
    $this->get('/register')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/Register'));
});

it('redirects authenticated users away from register', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/register')
        ->assertRedirect('/');
});

it('validates required fields', function () {
    $this->post('/register', [
        'name' => '',
        'email' => '',
        'password' => '',
    ])
        ->assertSessionHasErrors(['name', 'email', 'password']);
});

it('validates email is unique', function () {
    $user = User::factory()->create(['email' => 'member@marketmail.in']);

    $this->post('/register', [
        'name' => 'Test User',
        'email' => $user->email,
        'password' => 'password123',
    ])
        ->assertSessionHasErrors(['email' => __('validation.unique', ['attribute' => 'email'])]);
});

it('rejects registrations using a reserved example domain', function (string $email) {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Test User',
        'email' => $email,
        'password' => 'password123',
    ])->assertSessionHasErrors([
        'email' => 'This domain is reserved for examples. Enter an email address you can verify.',
    ]);

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => $email]);
    Notification::assertNothingSent();
})->with([
    'member@example.com',
    'member@EXAMPLE.NET',
    'member@example.org',
    'member+alerts@news.mail.Example.Com',
    'member@example。org',
]);

it('validates password minimum length', function () {
    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'member@marketmail.in',
        'password' => 'short',
    ])
        ->assertSessionHasErrors(['password']);
});

it('registers a new user', function (string $email) {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Test User',
        'email' => $email,
        'password' => 'password123',
    ])
        ->assertRedirect('/profile');

    $user = User::where('email', $email)->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Test User');
    Notification::assertSentTo($user, VerifyEmail::class);
})->with([
    'member@marketmail.in',
    'member@myexample.com',
    'example.com@marketmail.in',
    'member@example.com.marketmail.in',
]);
