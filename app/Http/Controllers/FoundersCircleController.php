<?php

namespace App\Http\Controllers;

use App\Models\RecurringEnrollment;
use App\Services\FoundersCircleService;
use App\Services\TrialBillingService;
use Illuminate\Http\Request;

class FoundersCircleController extends Controller
{
    public function start(Request $request, FoundersCircleService $service)
    {
        $data = $request->validate(['interval' => 'required|in:month,year', 'accept_recurring' => 'required|accepted', 'monthly_amount_minor' => 'required|integer|min:1', 'annual_amount_minor' => 'required|integer|min:1']);
        $settings = \App\Models\FoundersCircleSetting::find(1);
        abort_unless($settings && $settings->is_active, 422, 'Founders Circle is currently unavailable.');
        $field = $data['interval'] === 'month' ? 'monthly_amount_minor' : 'annual_amount_minor';
        if ((int) $data[$field] !== $settings->$field) {
            if ($request->is('api/*')) return response()->json(['message' => 'The Founders Circle price has changed. Please review the current price before continuing.'], 422);
            return back()->withInput()->with('error', 'The Founders Circle price has changed. Please review the current price before continuing.');
        }
        $session = $service->checkout($request->user(), $data['interval'], (int) $data[$field]);
        if ($request->is('api/*')) return response()->json(['checkout_url' => $session['url'], 'session_id' => $session['id'], 'mode' => $session['mode'] ?? null]);
        return redirect()->away($session['url']);
    }

    public function success(Request $request, TrialBillingService $stripe, FoundersCircleService $service)
    {
        $data = $request->validate(['session_id' => 'required|string|regex:/^cs_[a-zA-Z0-9_]+$/']);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        abort_unless((int) ($session['metadata']['user_id'] ?? 0) === (int) $request->user()->id, 403);
        $enrollment = $service->confirm($session);
        if ($request->is('api/*')) return response()->json(['subscription' => $enrollment]);
        if (($session['mode'] ?? '') === 'setup' && $enrollment->status === 'trialing') {
            return redirect()->route('user.subscriptions')->with('subscription_notice', 'trial_started');
        }
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'activated');
    }

    public function cancel(Request $request, RecurringEnrollment $enrollment, FoundersCircleService $service)
    {
        abort_unless((int) $enrollment->user_id === (int) $request->user()->id && $enrollment->kind === 'founders', 403);
        $pendingCheckout = $enrollment->status === 'pending';
        $service->cancel($enrollment);
        if ($request->is('api/*')) return response()->json(['message' => 'Founders Circle renewal has been canceled.']);
        if ($pendingCheckout) return redirect()->route('user.subscriptions')->with('subscription_notice', 'checkout_canceled');
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'canceled');
    }
}
