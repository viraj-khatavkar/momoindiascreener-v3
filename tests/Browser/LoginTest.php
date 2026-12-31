<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;

it('shows validation errors', function () {
    $page = visit('/login')
        ->fill('email', '')
        ->fill('password', '')
        ->press('Sign In')
        ->assertSee('The email field is required.')
        ->assertSee('The password field is required.');

    $this->assertGuest();
});

it('shows correct message for invalid credentials', function () {
    $page = visit('/login')
        ->uncheck('remember_me')
        ->fill('email', 'abc@example.com')
        ->fill('password', 'secret@123')
        ->press('Sign In')
        ->assertSee('The provided credentials do not match our records.')
        ->assertNotChecked('remember_me');

    $this->assertGuest();
});

it('respects the sign-in choice when the user returns after an idle session', function (bool $remember) {
    $user = User::factory()->create();
    $page = visit('/login')->resize(390, 844)->assertChecked('remember_me');

    if (! $remember) {
        $page->uncheck('remember_me');
    }

    $page->fill('email', $user->email)
        ->fill('password', 'password')
        ->press('Sign In')
        ->assertPathIs('/');
    $this->assertAuthenticatedAs($user);

    $this->travel(config('session.lifetime') + 1)->minutes();
    $this->flushSession();
    Auth::forgetGuards();

    $page->navigate('/profile')
        ->assertPathIs($remember ? '/profile' : '/login')
        ->assertNoJavaScriptErrors();
})->with(['default' => true, 'opted out' => false]);

it('logs out an authenticated user', function () {
    $user = User::factory()->create();

    loginAs($user->email);

    visit('/logout')
        ->assertPathIs('/login');

    $this->assertGuest();
});
