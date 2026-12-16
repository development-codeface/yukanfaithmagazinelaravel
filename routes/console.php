<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('trials:sync', function () {
    if (!config('services.stripe.secret')) {
        $this->error('Stripe secret key is not configured.');
        return 1;
    }
    $failed = 0;
    \App\Models\TrialEnrollment::query()
        ->where(function ($query) {
            $query->whereNotNull('stripe_subscription_id')->orWhereNotNull('checkout_session_id');
        })
        ->eachById(function ($enrollment) use (&$failed) {
            try {
                app(\App\Services\TrialBillingService::class)->reconcile($enrollment);
            } catch (\Throwable $exception) {
                report($exception);
                $this->error('Unable to sync trial enrollment '.$enrollment->id.'. See application logs.');
                $failed++;
            }
        });
    $this->info('Trial billing sync finished. Failures: '.$failed);
    return $failed ? 1 : 0;
})->purpose('Verify trial Checkout and annual payments directly with Stripe');

Schedule::command('trials:sync')->everyMinute()->withoutOverlapping();

Artisan::command('founders:sync', function () {
    if (!config('services.stripe.secret')) { $this->error('Stripe secret key is not configured.'); return 1; }
    $failed = 0;
    \App\Models\RecurringEnrollment::where('kind', 'founders')
        ->where(function ($q) { $q->whereNotNull('stripe_checkout_session_id')->orWhereNotNull('stripe_subscription_id'); })
        ->eachById(function ($enrollment) use (&$failed) {
            try { app(\App\Services\FoundersCircleService::class)->reconcile($enrollment); }
            catch (\Throwable $exception) { report($exception); $this->error('Unable to sync Founders Circle enrollment '.$enrollment->id.'.'); $failed++; }
        });
    $this->info('Founders Circle sync finished. Failures: '.$failed);
    return $failed ? 1 : 0;
})->purpose('Recover Founders Circle payment setups and paid invoices');

Schedule::command('founders:sync')->everyMinute()->withoutOverlapping();

Artisan::command('magazine-subscriptions:sync', function () {
    if (!config('services.stripe.secret')) { $this->error('Stripe secret key is not configured.'); return 1; }
    $failed = 0;
    \App\Models\RecurringEnrollment::where('kind', 'magazine')
        ->where(function ($q) { $q->whereNotNull('stripe_checkout_session_id')->orWhereNotNull('stripe_subscription_id'); })
        ->eachById(function ($enrollment) use (&$failed) {
            try { app(\App\Services\MagazineRecurringService::class)->reconcile($enrollment); }
            catch (\Throwable $exception) { report($exception); $this->error('Unable to sync magazine enrollment '.$enrollment->id.'.'); $failed++; }
        });
    $this->info('Magazine subscription sync finished. Failures: '.$failed);
    return $failed ? 1 : 0;
})->purpose('Recover magazine subscription setups and verify recurring payments');

Schedule::command('magazine-subscriptions:sync')->everyMinute()->withoutOverlapping();

Artisan::command('upgrades:sync', function () {
    if (!config('services.stripe.secret')) { $this->error('Stripe secret key is not configured.'); return 1; }
    $failed = 0;
    \App\Models\SubscriptionUpgrade::where('status', 'pending')->eachById(function ($upgrade) use (&$failed) {
        try { app(\App\Services\SubscriptionUpgradeService::class)->reconcile($upgrade); }
        catch (\Throwable $exception) { report($exception); $failed++; $this->error('Unable to sync upgrade '.$upgrade->id.'. See logs.'); }
    });
    $this->info('Upgrade payment sync finished. Failures: '.$failed);
    return $failed ? 1 : 0;
})->purpose('Recover and verify subscription upgrade payments');

Schedule::command('upgrades:sync')->everyMinute()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
