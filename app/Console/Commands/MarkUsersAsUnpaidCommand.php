<?php

namespace App\Console\Commands;

use App\Enums\PlanEnum;
use App\Mail\SubscriptionExpired;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class MarkUsersAsUnpaidCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'billing:mark-users-as-unpaid';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Expires paid subscriptions ending today or earlier';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $dueUsers = User::query()
            ->where('is_paid', true)
            ->where('plan_ends_at', '<=', now('Asia/Kolkata')->toDateString())
            ->lazyById();

        foreach ($dueUsers as $user) {
            $user->is_paid = false;
            if ($user->is_newsletter_paid) {
                $user->is_newsletter_paid = $user->orders()->paid()->where('plan', PlanEnum::Newsletter)->exists();
            }
            $user->save();

            Mail::to($user)->queue((new SubscriptionExpired($user))->afterCommit());
        }
    }
}
