<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Inertia\Response;

class SubscriptionExpiriesController extends Controller
{
    public function __invoke(): Response
    {
        $today = today('Asia/Kolkata')->toImmutable();
        $members = User::query()->select(['id', 'name', 'email', 'plan_ends_at']);

        return inertia('Admin/SubscriptionExpiries', [
            'today' => $today->toDateString(),
            'recentlyEnded' => (clone $members)
                ->whereBetween('plan_ends_at', [$today->subDays(15)->toDateString(), $today->toDateString()])
                ->orderByDesc('plan_ends_at')->orderBy('name')->orderBy('id')->get(),
            'endingSoon' => $members
                ->where('is_paid', true)
                ->whereBetween('plan_ends_at', [$today->addDay()->toDateString(), $today->addDays(15)->toDateString()])
                ->orderBy('plan_ends_at')->orderBy('name')->orderBy('id')->get(),
        ]);
    }
}
