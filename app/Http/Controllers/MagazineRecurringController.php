<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Services\MagazineRecurringService;
use App\Services\TrialBillingService;
use App\Support\PackageSelection;
use App\Support\PrintDelivery;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MagazineRecurringController extends Controller
{
    public function start(Request $request, Plan $plan, MagazineRecurringService $service)
    {
        $request->validate(['accept_recurring_billing' => 'required|accepted']);
        abort_unless((int) $plan->status === 1 && !$plan->isTrial(), 422, 'This plan is unavailable.');
        abort_unless((int) $plan->duration === 1 && in_array($plan->duration_type, ['months', 'years'], true), 422, 'Choose a monthly or annual plan.');
        $selectedPlan = PackageSelection::forRequest($request, $plan);
        abort_if((float) $selectedPlan->selected_support_amount > 0, 422, 'Optional one-time support is unavailable for this checkout.');
        $address = PrintDelivery::validate($request, $selectedPlan);

        try {
            $session = $service->checkout($request->user(), $selectedPlan, $address);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 502 && $exception->getStatusCode() !== 503) throw $exception;
            if ($request->is('api/*')) return response()->json(['message' => 'Unable to contact the payment provider. Please try again.'], $exception->getStatusCode());
            return back()->withInput()->with('error', 'Unable to contact the payment provider. Please try again.');
        }
        if ($request->is('api/*')) return response()->json([
            'requires_payment_setup' => true, 'checkout_url' => $session['url'], 'session_id' => $session['id'], 'trial_days' => ($session['mode'] ?? 'setup') === 'subscription' ? 0 : 7,
        ]);
        return redirect()->away($session['url']);
    }

    public function success(Request $request, TrialBillingService $stripe, MagazineRecurringService $service)
    {
        $data = $request->validate(['session_id' => 'required|string|regex:/^cs_[a-zA-Z0-9_]+$/']);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        abort_unless((int) ($session['metadata']['user_id'] ?? 0) === (int) $request->user()->id, 403);
        $converted = RecurringEnrollment::where('user_id', $request->user()->id)
            ->where('kind', 'founders')->where('stripe_checkout_session_id', $data['session_id'])->first();
        if ($converted && \Illuminate\Support\Facades\Schema::hasTable('founders_trial_changes')
            && \App\Models\FoundersTrialChange::where('recurring_enrollment_id', $converted->id)->where('status', 'completed')->exists()) {
            if ($request->is('api/*')) return response()->json(['subscription' => $converted, 'message' => 'Your trial was changed to Founders Circle.']);
            return redirect()->route('user.subscriptions')->with('success', 'Your trial was changed to Founders Circle.');
        }
        $enrollment = $service->confirm($session);
        $message = ($session['mode'] ?? '') === 'subscription' ? 'Payment complete. Your subscription is active.' : 'Payment setup complete. Your seven-day trial has started.';
        if ($request->is('api/*')) return response()->json(['subscription' => $enrollment, 'message' => $message]);
        if (($session['mode'] ?? '') === 'setup' && $enrollment->status === 'trialing') {
            return redirect()->route('user.subscriptions')->with('subscription_notice', 'trial_started');
        }
        return redirect()->route('user.subscriptions')->with('success', $message);
    }

    public function cancel(Request $request, RecurringEnrollment $enrollment, MagazineRecurringService $service)
    {
        abort_unless((int) $enrollment->user_id === (int) $request->user()->id, 403);
        $pendingCheckout = $enrollment->status === 'pending';
        if ($enrollment->kind === 'founders' && \Illuminate\Support\Facades\Schema::hasTable('founders_trial_changes')
            && \App\Models\FoundersTrialChange::where('recurring_enrollment_id', $enrollment->id)->where('status', 'completed')->exists()) {
            app(\App\Services\FoundersCircleService::class)->cancel($enrollment);
        } else {
            abort_unless($enrollment->kind === 'magazine', 403);
            $service->cancel($enrollment);
        }
        if ($request->is('api/*')) return response()->json(['message' => 'Your subscription renewal has been canceled.']);
        if ($pendingCheckout) return redirect()->route('user.subscriptions')->with('success', 'Your pending checkout has been canceled.');
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'canceled');
    }
}
