<?php

namespace App\Http\Controllers;

use App\Models\RecurringEnrollment;
use App\Models\PrepaidFoundersChange;
use App\Services\PrepaidFoundersChangeService;
use App\Services\TrialBillingService;
use Illuminate\Http\Request;

class PrepaidFoundersChangeController extends Controller
{
    public function cancelPending(Request $request, PrepaidFoundersChange $change, PrepaidFoundersChangeService $service)
    {
        $service->cancelPending($request->user(), $change);
        if ($request->is('api/*')) return response()->json(['message' => 'The pending plan checkout was canceled.']);
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'checkout_canceled');
    }

    public function start(Request $request, RecurringEnrollment $enrollment, PrepaidFoundersChangeService $service)
    {
        $data = $request->validate(['interval' => 'sometimes|in:month,year', 'consented_amount' => 'required|integer|min:1', 'accept_recurring' => 'required|accepted']);
        $change = $service->start($request->user(), $enrollment, (int) $data['consented_amount'], $data['interval'] ?? 'year');
        $session = $service->checkout($change);
        if ($request->is('api/*')) return response()->json(['change_id' => $change->id, 'starts_at' => $change->starts_at, 'checkout_url' => $session['url'], 'session_id' => $session['id']]);
        return redirect()->away($session['url']);
    }

    public function success(Request $request, TrialBillingService $stripe, PrepaidFoundersChangeService $service)
    {
        $data = $request->validate(['session_id' => 'required|string|regex:/^cs_[a-zA-Z0-9_]+$/']);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        abort_unless((int) ($session['metadata']['user_id'] ?? 0) === (int) $request->user()->id, 403);
        $service->confirm($session);
        if ($request->is('api/*')) return response()->json(['message' => 'The Founders Circle change has been processed.']);
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'upgraded');
    }
}
