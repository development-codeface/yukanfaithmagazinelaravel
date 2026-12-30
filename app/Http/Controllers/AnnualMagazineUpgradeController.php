<?php

namespace App\Http\Controllers;

use App\Models\AnnualMagazineUpgrade;
use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Services\AnnualMagazineUpgradeService;
use App\Services\TrialBillingService;
use App\Support\PrintDelivery;
use Illuminate\Http\Request;

class AnnualMagazineUpgradeController extends Controller
{
    public function review(Request $request, AnnualMagazineUpgrade $upgrade)
    {
        abort_unless((int) $upgrade->user_id === (int) $request->user()->id, 403);
        abort_unless($upgrade->status === 'pending', 422, 'This upgrade is no longer awaiting payment.');
        if ($request->is('api/*')) return response()->json(['upgrade' => $upgrade->only(['id', 'target_kind', 'target_type', 'amount_minor', 'target_amount_minor', 'currency', 'period_end', 'status'])]);
        return redirect()->route('user.subscriptions', ['annual_upgrade' => $upgrade->id]);
    }

    public function prepare(Request $request, RecurringEnrollment $enrollment, AnnualMagazineUpgradeService $service)
    {
        $data = $request->validate([
            'target_kind' => 'nullable|in:magazine,founders',
            'target_type' => 'nullable|in:digital,both',
            'target_plan_id' => 'nullable|integer|exists:plans,id',
            'consented_amount' => 'required|integer|min:1',
        ]);
        $kind = $data['target_kind'] ?? 'magazine';
        $type = $kind === 'founders' ? 'digital' : ($data['target_type'] ?? 'both');
        $target = $kind === 'magazine' ? Plan::findOrFail($data['target_plan_id'] ?? 0) : null;
        $address = $type === 'both' ? PrintDelivery::address($request->input('delivery_address'), true) : [];
        $upgrade = $service->prepare($request->user(), $enrollment, $target, (int) $data['consented_amount'], $address, $kind, $type);
        if ($request->is('api/*')) return response()->json(['upgrade' => $upgrade->only(['id', 'target_kind', 'target_type', 'amount_minor', 'target_amount_minor', 'currency', 'period_end', 'status'])]);
        return redirect()->route('user.subscriptions', ['annual_upgrade' => $upgrade->id]);
    }

    public function checkout(Request $request, AnnualMagazineUpgrade $upgrade, AnnualMagazineUpgradeService $service)
    {
        $request->validate(['accept_upgrade' => 'required|accepted']);
        $session = $service->checkout($request->user(), $upgrade);
        if (!empty($session['expired'])) {
            if ($request->is('api/*')) return response()->json(['message' => 'Your upgrade quote expired. Please select the plan again for a new quote.'], 422);
            return redirect()->route('user.subscriptions')->with('error', 'Your upgrade quote expired. Please select the plan again for a new quote.');
        }
        if ($request->is('api/*')) return response()->json(['checkout_url' => $session['url'], 'session_id' => $session['id']]);
        return redirect()->away($session['url']);
    }

    public function cancelPending(Request $request, AnnualMagazineUpgrade $upgrade, AnnualMagazineUpgradeService $service)
    {
        $service->cancelPending($request->user(), $upgrade);
        if ($request->is('api/*')) return response()->json(['message' => 'The pending upgrade was canceled.']);
        return redirect()->route('user.subscriptions')->with('success', 'The pending upgrade was canceled.')->with('subscription_action', 'canceled');
    }

    public function success(Request $request, TrialBillingService $stripe, AnnualMagazineUpgradeService $service)
    {
        $data = $request->validate(['session_id' => 'required|string|regex:/^cs_[a-zA-Z0-9_]+$/']);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        abort_unless((int) ($session['metadata']['user_id'] ?? 0) === (int) $request->user()->id, 403);
        $service->confirm($session);
        if ($request->is('api/*')) return response()->json(['message' => 'Your annual upgrade has been processed.']);
        return redirect()->route('user.subscriptions')->with('subscription_notice', 'upgraded');
    }
}
