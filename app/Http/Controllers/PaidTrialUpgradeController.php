<?php

namespace App\Http\Controllers;

use App\Models\PaidTrialUpgrade;
use App\Services\PaidTrialUpgradeService;
use App\Services\TrialBillingService;
use Illuminate\Http\Request;

class PaidTrialUpgradeController extends Controller
{
    public function resume(Request $request, PaidTrialUpgrade $change, PaidTrialUpgradeService $service)
    {
        abort_unless((int) $change->user_id === (int) $request->user()->id, 403);
        $session = $service->checkout($change);
        if ($request->is('api/*')) return response()->json(['change_id' => $change->id, 'checkout_url' => $session['url'], 'session_id' => $session['id']]);
        return redirect()->away($session['url']);
    }

    public function abandon(Request $request, PaidTrialUpgrade $change, PaidTrialUpgradeService $service)
    {
        $service->abandon($request->user(), $change);
        if ($request->is('api/*')) return response()->json(['message' => 'The upgrade checkout was canceled and your original trial continues.']);
        return redirect()->route('user.subscriptions')->with('success', 'The upgrade checkout was canceled and your original trial continues.')->with('subscription_action', 'canceled');
    }

    public function canceled()
    {
        return redirect()->route('user.subscriptions')->with('error', 'The upgrade checkout is still pending. You can resume or cancel it from your account.');
    }

    public function success(Request $request, TrialBillingService $stripe, PaidTrialUpgradeService $service)
    {
        $data = $request->validate(['session_id' => 'required|string']);
        $change = PaidTrialUpgrade::where('checkout_session_id', $data['session_id'])->firstOrFail();
        abort_unless((int) $change->user_id === (int) $request->user()->id, 403);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        $service->confirm($session);
        if ($request->is('api/*')) return response()->json(['message' => 'Your upgrade payment was processed.', 'status' => $change->fresh()->status]);
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'upgraded');
    }
}
