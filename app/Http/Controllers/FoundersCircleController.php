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
        if ((int) $data[$field] !== $settings->$field) return back()->withInput()->with('error', 'The Founders Circle price has changed. Please review the current price before continuing.');
        return redirect()->away($service->checkout($request->user(), $data['interval'], (int) $data[$field])['url']);
    }

    public function success(Request $request, TrialBillingService $stripe, FoundersCircleService $service)
    {
        $data = $request->validate(['session_id' => 'required|string|regex:/^cs_[a-zA-Z0-9_]+$/']);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        abort_unless((int) ($session['metadata']['user_id'] ?? 0) === (int) $request->user()->id, 403);
        $enrollment = $service->confirm($session);
        if (($session['mode'] ?? '') === 'setup' && $enrollment->status === 'trialing') {
            return redirect()->route('user.subscriptions')->with('subscription_notice', 'trial_started');
        }
        return redirect()->route('user.subscriptions')->with('success', ($session['mode'] ?? '') === 'subscription'
            ? 'Payment complete. Your Founders Circle subscription is active.'
            : 'Founders Circle payment setup is complete. Your seven-day trial has started.');
    }

    public function cancel(Request $request, RecurringEnrollment $enrollment, FoundersCircleService $service)
    {
        abort_unless((int) $enrollment->user_id === (int) $request->user()->id && $enrollment->kind === 'founders', 403);
        $pendingCheckout = $enrollment->status === 'pending';
        $service->cancel($enrollment);
        if ($pendingCheckout) return redirect()->route('user.subscriptions')->with('success', 'Your pending checkout has been canceled.');
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'canceled');
    }
}
