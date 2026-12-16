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
            'requires_payment_setup' => true, 'checkout_url' => $session['url'], 'session_id' => $session['id'], 'trial_days' => 7,
        ]);
        return redirect()->away($session['url']);
    }

    public function success(Request $request, TrialBillingService $stripe, MagazineRecurringService $service)
    {
        $data = $request->validate(['session_id' => 'required|string|regex:/^cs_[a-zA-Z0-9_]+$/']);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        abort_unless((int) ($session['metadata']['user_id'] ?? 0) === (int) $request->user()->id, 403);
        $enrollment = $service->confirm($session);
        if ($request->is('api/*')) return response()->json(['subscription' => $enrollment, 'message' => 'Payment setup complete. Your seven-day trial has started.']);
        return redirect()->route('user.subscriptions')->with('success', 'Payment setup complete. Your seven-day trial has started.');
    }

    public function cancel(Request $request, RecurringEnrollment $enrollment, MagazineRecurringService $service)
    {
        abort_unless((int) $enrollment->user_id === (int) $request->user()->id && $enrollment->kind === 'magazine', 403);
        $service->cancel($enrollment);
        if ($request->is('api/*')) return response()->json(['message' => 'Your subscription renewal has been canceled.']);
        return redirect()->route('user.subscriptions')->with('success', 'Your subscription renewal has been canceled.');
    }
}
