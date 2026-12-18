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
    public function prepare(Request $request, RecurringEnrollment $enrollment, AnnualMagazineUpgradeService $service)
    {
        $data = $request->validate(['target_plan_id' => 'required|integer|exists:plans,id', 'consented_amount' => 'required|integer|min:1']);
        $address = PrintDelivery::address($request->input('delivery_address'));
        $upgrade = $service->prepare($request->user(), $enrollment, Plan::findOrFail($data['target_plan_id']), (int) $data['consented_amount'], $address);
        return view('user.annual-magazine-upgrade', ['upgrade' => $upgrade]);
    }

    public function checkout(Request $request, AnnualMagazineUpgrade $upgrade, AnnualMagazineUpgradeService $service)
    {
        $request->validate(['accept_upgrade' => 'required|accepted']);
        $session = $service->checkout($request->user(), $upgrade);
        if (!empty($session['expired'])) return redirect()->route('user.subscriptions')->with('error', 'Your upgrade quote expired. Please select the plan again for a new quote.');
        return redirect()->away($session['url']);
    }

    public function cancelPending(Request $request, AnnualMagazineUpgrade $upgrade, AnnualMagazineUpgradeService $service)
    {
        $service->cancelPending($request->user(), $upgrade);
        return redirect()->route('user.subscriptions')->with('success', 'The pending upgrade was canceled.');
    }

    public function success(Request $request, TrialBillingService $stripe, AnnualMagazineUpgradeService $service)
    {
        $data = $request->validate(['session_id' => 'required|string|regex:/^cs_[a-zA-Z0-9_]+$/']);
        $session = $stripe->stripe('GET', 'checkout/sessions/'.$data['session_id']);
        abort_unless((int) ($session['metadata']['user_id'] ?? 0) === (int) $request->user()->id, 403);
        $service->confirm($session);
        return redirect()->route('user.subscriptions')->with('success', 'Your annual Print + Digital upgrade is active.');
    }
}
