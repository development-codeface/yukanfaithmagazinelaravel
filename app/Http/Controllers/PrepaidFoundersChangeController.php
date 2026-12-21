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
        return redirect()->route('user.subscriptions')->with('success', 'The pending plan checkout was canceled.');
    }

    public function start(Request $request, RecurringEnrollment $enrollment, PrepaidFoundersChangeService $service)
    {
        $data = $request->validate(['interval' => 'sometimes|in:month,year', 'consented_amount' => 'required|integer|min:1', 'accept_recurring' => 'required|accepted']);
        $change = $service->start($request->user(), $enrollment, (int) $data['consented_amount'], $data['interval'] ?? 'year');
        return redirect()->away($service->checkout($change)['url']);
    }

    public function success(Request $request, TrialBillingService $stripe, PrepaidFoundersChangeService $service)
    {
        $data = $request->validate(['session_id' => 'required|string|regex:/^cs_[a-zA-Z0-9_]+$/']);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        abort_unless((int) ($session['metadata']['user_id'] ?? 0) === (int) $request->user()->id, 403);
        $service->confirm($session);
        return redirect()->route('user.subscriptions')->with('success', 'Payment received. Your Founders Circle plan is scheduled to start after your current plan ends.');
    }
}
