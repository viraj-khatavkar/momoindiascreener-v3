<?php

namespace App\Policies;

use App\Models\Screen;
use App\Models\User;

class ScreenPolicy
{
    public function view(User $user, Screen $screen): bool
    {
        return in_array($screen->id, Screen::PUBLIC_SCREENS, true) || $this->update($user, $screen);
    }

    public function create(User $user): bool
    {
        return $user->is_paid;
    }

    public function duplicate(User $user, Screen $screen): bool
    {
        return $this->create($user) && $this->view($user, $screen);
    }

    public function update(User $user, Screen $screen): bool
    {
        return $user->is_paid && $screen->user_id === $user->id;
    }

    public function delete(User $user, Screen $screen): bool
    {
        return $this->update($user, $screen);
    }
}
