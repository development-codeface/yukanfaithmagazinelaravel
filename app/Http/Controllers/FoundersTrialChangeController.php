<?php

namespace App\Http\Controllers;

use App\Models\RecurringEnrollment;
use App\Services\PaidTrialUpgradeService;
use Illuminate\Http\Request;

class FoundersTrialChangeController extends Controller
{
    public function store(Request $request, RecurringEnrollment $enrollment, PaidTrialUpgradeService $service)
    {
        $data = $request->validate(['interval' => 'required|in:month,year', 'consented_amount' => 'required|integer|min:1', 'accept_recurring' => 'required|accepted']);
        $change = $service->start($request->user(), $enrollment, 'founders', $data['interval'], (int) $data['consented_amount']);
        $session = $service->checkout($change);
        if ($request->is('api/*')) return response()->json(['change_id' => $change->id, 'checkout_url' => $session['url'], 'session_id' => $session['id']]);
        return redirect()->away($session['url']);
    }
}
