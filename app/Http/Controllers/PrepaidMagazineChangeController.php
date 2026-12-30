<?php

namespace App\Http\Controllers;

use App\Models\RecurringEnrollment;
use App\Models\PrepaidMagazineChange;
use App\Services\PrepaidMagazineChangeService;
use App\Services\TrialBillingService;
use Illuminate\Http\Request;

class PrepaidMagazineChangeController extends Controller
{
    public function cancelPending(Request $request, PrepaidMagazineChange $change, PrepaidMagazineChangeService $service)
    {
        $service->cancelPending($request->user(), $change);
        if ($request->is('api/*')) return response()->json(['message' => 'The pending plan checkout was canceled.']);
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'checkout_canceled');
    }

    public function start(Request $request, RecurringEnrollment $enrollment, PrepaidMagazineChangeService $service)
    {
        $data = $request->validate(['target_plan_id' => 'required|integer|exists:plans,id', 'target_delivery_type' => 'sometimes|in:digital,both', 'consented_amount' => 'required|integer|min:1', 'accept_recurring' => 'required|accepted']);
        $address = $request->filled('delivery_address') ? \App\Support\PrintDelivery::address($request->input('delivery_address'), true) : [];
        $change = $service->start($request->user(), $enrollment, (int) $data['target_plan_id'], (int) $data['consented_amount'], $address, $data['target_delivery_type'] ?? 'both');
        $session = $service->checkout($change);
        if ($request->is('api/*')) return response()->json(['change_id' => $change->id, 'starts_at' => $change->starts_at, 'checkout_url' => $session['url'], 'session_id' => $session['id']]);
        return redirect()->away($session['url']);
    }

    public function success(Request $request, TrialBillingService $stripe, PrepaidMagazineChangeService $service)
    {
        $data = $request->validate(['session_id' => 'required|string|regex:/^cs_[a-zA-Z0-9_]+$/']);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        abort_unless((int) ($session['metadata']['user_id'] ?? 0) === (int) $request->user()->id, 403);
        $service->confirm($session);
        if ($request->is('api/*')) return response()->json(['message' => 'The plan change has been processed.']);
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'upgraded');
    }
}
