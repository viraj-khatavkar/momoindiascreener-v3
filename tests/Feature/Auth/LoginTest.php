<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;

it('shows the login page', function () {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/Login'));
});

it('redirects authenticated users away from login', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/login')
        ->assertRedirect('/');
});

it('validates required fields', function () {
    $this->post('/login', [
        'email' => '',
        'password' => '',
    ])
        ->assertSessionHasErrors(['email', 'password']);
});

it('shows error for invalid credentials', function () {
    $this->post('/login', [
        'email' => 'abc@example.com',
        'password' => 'secret@123',
    ])
        ->assertSessionHasErrors(['email']);

    $this->assertGuest();
});

it('logs in without a persistent cookie when remember me is off', function (array $options) {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
        ...$options,
    ])
        ->assertRedirect('/')
        ->assertCookieMissing(Auth::getRecallerName());

    $this->assertAuthenticatedAs($user);
})->with([
    'unchecked checkbox' => [[]],
    'explicit false' => [['remember_me' => false]],
    'zero' => [['remember_me' => '0']],
]);

it('restores a remembered login after the idle session expires', function () {
    $this->freezeSecond();
    $user = User::factory()->create(['remember_token' => null]);
    $cookie = Auth::getRecallerName();

    $login = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
        'remember_me' => '1',
    ])
        ->assertRedirect('/')
        ->assertCookie($cookie);

    $remember = $login->getCookie($cookie);
    expect($remember->getExpiresTime())->toBe(now()->addDays(30)->timestamp);

    $this->travel(config('session.lifetime') + 1)->minutes();
    $this->flushSession();
    Auth::forgetGuards();

    $this->withCookie($cookie, $remember->getValue())
        ->get('/profile')
        ->assertOk();

    $this->assertAuthenticatedAs($user);
    expect(Auth::viaRemember())->toBeTrue();

    $this->get('/logout')->assertCookieExpired($cookie);
    $this->assertGuest();

    Auth::forgetGuards();
    $this->withCookie($cookie, $remember->getValue())
        ->get('/profile')
        ->assertRedirectToRoute('login');
});

it('logs out an authenticated user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/logout')
        ->assertRedirect('/login');

    $this->assertGuest();
});
