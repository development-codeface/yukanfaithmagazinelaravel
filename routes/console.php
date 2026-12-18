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
        ->where(function ($q) { $q->whereNotNull('stripe_checkout_session_id')->orWhereNotNull('stripe_subscription_id')->orWhereNotNull('stripe_schedule_id'); })
        ->eachById(function ($enrollment) use (&$failed) {
            try { app(\App\Services\FoundersCircleService::class)->reconcile($enrollment); }
            catch (\Throwable $exception) { report($exception); $this->error('Unable to sync Founders Circle enrollment '.$enrollment->id.'.'); $failed++; }
        });
    $this->info('Founders Circle sync finished. Failures: '.$failed);
    return $failed ? 1 : 0;
})->purpose('Recover Founders Circle payment setups and paid invoices');

Schedule::command('founders:sync')->everyMinute()->withoutOverlapping();

Artisan::command('founders-prepaid:sync', function () {
    if (!config('services.stripe.secret')) return 1;
    $failed = 0;
    \App\Models\PrepaidFoundersChange::where(function ($query) {
        $query->where('status', 'paid')->orWhere(fn ($pending) => $pending->where('status', 'pending')->whereNotNull('checkout_session_id'));
    })->eachById(function ($change) use (&$failed) {
        try {
            $service = app(\App\Services\PrepaidFoundersChangeService::class);
            if ($change->status === 'paid') $service->process($change);
            else {
                $session = app(\App\Services\TrialBillingService::class)->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
                if (($session['status'] ?? '') === 'complete') $service->confirm($session);
            }
        }
        catch (\Throwable $exception) { report($exception); $failed++; }
    });
    return $failed ? 1 : 0;
})->purpose('Recover prepaid Founders Circle changes');

Schedule::command('founders-prepaid:sync')->everyMinute()->withoutOverlapping();

Artisan::command('magazine-prepaid:sync', function () {
    if (!config('services.stripe.secret')) return 1;
    $failed = 0;
    \App\Models\PrepaidMagazineChange::where(function ($query) {
        $query->where('status', 'paid')->orWhere(fn ($pending) => $pending->where('status', 'pending')->whereNotNull('checkout_session_id'));
    })->eachById(function ($change) use (&$failed) {
        try {
            $service = app(\App\Services\PrepaidMagazineChangeService::class);
            if ($change->status === 'paid') $service->process($change);
            else {
                $session = app(\App\Services\TrialBillingService::class)->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
                if (($session['status'] ?? '') === 'complete') $service->confirm($session);
            }
        } catch (\Throwable $exception) { report($exception); $failed++; }
    });
    return $failed ? 1 : 0;
})->purpose('Recover prepaid annual magazine changes');

Schedule::command('magazine-prepaid:sync')->everyMinute()->withoutOverlapping();

Artisan::command('annual-magazine-upgrades:sync', function () {
    if (!config('services.stripe.secret') || !\Illuminate\Support\Facades\Schema::hasTable('annual_magazine_upgrades')) return 1;
    $failed = 0;
    \App\Models\AnnualMagazineUpgrade::where(function ($q) {
        $q->where('status', 'paid')->orWhere(fn ($p) => $p->where('status', 'pending')->where(function ($p) {
            $p->whereNotNull('checkout_session_id')->orWhereNotNull('checkout_expires_at');
        }));
    })->eachById(function ($change) use (&$failed) {
        try {
            $service = app(\App\Services\AnnualMagazineUpgradeService::class);
            if ($change->status === 'paid') $service->process($change);
            else {
                $session = $change->checkout_session_id
                    ? app(\App\Services\TrialBillingService::class)->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id)
                    : $service->checkout(\App\Models\User::findOrFail($change->user_id), $change);
                if (($session['status'] ?? '') === 'complete') $service->confirm($session);
                elseif (($session['status'] ?? '') === 'expired') $change->update(['status' => 'expired']);
            }
        } catch (\Throwable $exception) { report($exception); $failed++; }
    });
    return $failed ? 1 : 0;
})->purpose('Recover annual magazine upgrades');

Schedule::command('annual-magazine-upgrades:sync')->everyMinute()->withoutOverlapping();

Artisan::command('scheduled-founders:sync', function () {
    if (!config('services.stripe.secret')) return 1;
    $failed = 0;
    \App\Models\ScheduledMembershipChange::whereIn('status', ['pending', 'canceling'])->eachById(function ($change) use (&$failed) {
        try {
            $service = app(\App\Services\ScheduledFoundersUpgradeService::class);
            if ($change->status === 'canceling') $service->finishCancellation($change);
            else $service->process($change);
        }
        catch (\Throwable $exception) { report($exception); $failed++; }
    });
    return $failed ? 1 : 0;
})->purpose('Recover interrupted scheduled Founders Circle changes');

Schedule::command('scheduled-founders:sync')->everyMinute()->withoutOverlapping();

Artisan::command('magazine-subscriptions:sync', function () {
    if (!config('services.stripe.secret')) { $this->error('Stripe secret key is not configured.'); return 1; }
    $failed = 0;
    \App\Models\RecurringEnrollment::where('kind', 'magazine')
        ->where(function ($q) { $q->whereNotNull('stripe_checkout_session_id')->orWhereNotNull('stripe_subscription_id')->orWhereNotNull('stripe_schedule_id'); })
        ->eachById(function ($enrollment) use (&$failed) {
            try { app(\App\Services\MagazineRecurringService::class)->reconcile($enrollment); }
            catch (\Throwable $exception) { report($exception); $this->error('Unable to sync magazine enrollment '.$enrollment->id.'.'); $failed++; }
        });
    $this->info('Magazine subscription sync finished. Failures: '.$failed);
    return $failed ? 1 : 0;
})->purpose('Recover magazine subscription setups and verify recurring payments');

Schedule::command('magazine-subscriptions:sync')->everyMinute()->withoutOverlapping();

Artisan::command('recurring-trial-changes:sync', function () {
    if (!config('services.stripe.secret')) return 1;
    $failed = 0;
    \App\Models\RecurringTrialChange::where('status', 'pending')->eachById(function ($change) use (&$failed) {
        try { app(\App\Services\RecurringTrialUpgradeService::class)->process($change); }
        catch (\Throwable $exception) { report($exception); $failed++; }
    });
    return $failed ? 1 : 0;
})->purpose('Recover interrupted trial plan changes');

Schedule::command('recurring-trial-changes:sync')->everyMinute()->withoutOverlapping();

Artisan::command('founders-trial-changes:sync', function () {
    if (!config('services.stripe.secret')) return 1;
    $failed = 0;
    \App\Models\FoundersTrialChange::where('status', 'pending')->eachById(function ($change) use (&$failed) {
        try { app(\App\Services\FoundersTrialChangeService::class)->process($change); }
        catch (\Throwable $exception) { report($exception); $failed++; }
    });
    return $failed ? 1 : 0;
})->purpose('Recover interrupted Founders Circle trial changes');

Schedule::command('founders-trial-changes:sync')->everyMinute()->withoutOverlapping();

Artisan::command('paid-trial-upgrades:sync', function () {
    if (!config('services.stripe.secret') || !\Illuminate\Support\Facades\Schema::hasTable('paid_trial_upgrades')) return 1;
    $failed = 0;
    \App\Models\PaidTrialUpgrade::whereIn('status', ['guarding', 'pending', 'paid'])->eachById(function ($change) use (&$failed) {
        try {
            $service = app(\App\Services\PaidTrialUpgradeService::class);
            if ($change->status === 'paid') { $service->process($change); return; }
            if (!$change->checkout_session_id) { $service->checkout($change); $change->refresh(); }
            $session = app(\App\Services\TrialBillingService::class)->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
            if (($session['status'] ?? '') === 'complete') $service->confirm($session);
            elseif (($session['status'] ?? '') === 'expired') $service->abandon(\App\Models\User::findOrFail($change->user_id), $change);
        } catch (\Throwable $exception) { report($exception); $failed++; }
    });
    return $failed ? 1 : 0;
})->purpose('Recover immediate paid trial upgrades');

Schedule::command('paid-trial-upgrades:sync')->everyMinute()->withoutOverlapping();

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
