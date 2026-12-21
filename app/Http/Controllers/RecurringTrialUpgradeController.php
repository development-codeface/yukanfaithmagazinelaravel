<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Services\PaidTrialUpgradeService;
use App\Support\PrintDelivery;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class RecurringTrialUpgradeController extends Controller
{
    public function store(Request $request, RecurringEnrollment $enrollment, PaidTrialUpgradeService $service)
    {
        abort_unless((int) $enrollment->user_id === (int) $request->user()->id, 403);
        $data = $request->validate(['plan_id' => 'required|integer|exists:plans,id', 'delivery_type' => 'required|in:digital,both',
            'expected_amount_minor' => 'required|integer|min:1', 'accept_recurring_billing' => 'required|accepted']);
        $plan = Plan::findOrFail($data['plan_id']);
        $address = $data['delivery_type'] === 'both'
            ? PrintDelivery::address($request->input('delivery_address', $enrollment->delivery_type === 'both' ? $enrollment->delivery_address : null), $request->filled('delivery_address'))
            : [];
        try {
            $interval = $plan->duration_type === 'months' && (int) $plan->duration === 1 ? 'month' : 'year';
            $change = $service->start($request->user(), $enrollment, 'magazine', $interval, (int) $data['expected_amount_minor'], $plan, $data['delivery_type'], $address);
            return redirect()->away($service->checkout($change)['url']);
        } catch (HttpExceptionInterface $exception) {
            if (!in_array($exception->getStatusCode(), [502, 503], true)) throw $exception;
            return back()->withInput()->with('error', 'The plan change could not be confirmed. Please try again.');
        }
    }
}
