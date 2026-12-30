<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Models\Plan;
use App\Models\FoundersCircleSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PlanController extends Controller
{
    /**
     * Display active subscription plans for mobile/web clients.
     */
    public function index(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:255']);
        $current = $this->currentPackages($request);
        $plans = Plan::query()
            ->with('trialConversionPlan')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->get('search');

                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->get()
            ->filter(fn (Plan $plan) => $this->isActive($plan))
            ->values();

        foreach ($plans as $plan) {
            $plan->setAttribute('current_formats', $current->get($plan->id, collect())->pluck('delivery_type')->all());
        }
        $founders = Schema::hasTable('founders_circle_settings') ? FoundersCircleSetting::find(1) : null;
        $foundersEnrollment = $request->user() && Schema::hasTable('recurring_enrollments') && Schema::hasTable('recurring_payments')
            ? $request->user()->activeFoundersEnrollments()->latest('id')->first() : null;
        $foundersCircle = $founders?->is_active && (!$request->filled('search') || stripos('Founders Circle', $request->input('search')) !== false)
            ? [
                'type' => 'founders_circle', 'name' => 'Founders Circle', 'currency' => 'USD',
                'includes_digital' => true, 'includes_print' => false, 'requires_delivery_address' => false,
                'is_current' => (bool) $foundersEnrollment, 'current_interval' => $foundersEnrollment?->interval,
                'monthly_price' => number_format($founders->monthly_amount_minor / 100, 2, '.', ''),
                'annual_price' => number_format($founders->annual_amount_minor / 100, 2, '.', ''),
                'monthly_amount_minor' => $founders->monthly_amount_minor, 'annual_amount_minor' => $founders->annual_amount_minor,
                'trial_days' => 7, 'auto_renew' => true,
                'trial_eligible' => $request->user() && Schema::hasTable('recurring_enrollments')
                    ? !app(\App\Services\ReturningSubscriberCheckout::class)->hasUsedTrial($request->user()) : null,
                'checkout_endpoint' => url('/api/user/founders-circle/checkout'),
                'confirm_endpoint' => url('/api/user/founders-circle/confirm'),
                'cancel_endpoint' => $foundersEnrollment ? url('/api/user/founders-circle/'.$foundersEnrollment->id.'/cancel') : null,
            ] : null;
        return PlanResource::collection($plans)->additional(['founders_circle' => $foundersCircle])->response()->header('Cache-Control', 'private, no-store');
    }

    /**
     * Display one active subscription plan.
     */
    public function show(Request $request, Plan $plan)
    {
        $current = $this->currentPackages($request);
        if (!$this->isActive($plan)) {
            return response()->json([
                'message' => 'Plan not found.',
            ], 404);
        }

        $plan->setAttribute('current_formats', $current->get($plan->id, collect())->pluck('delivery_type')->all());
        return (new PlanResource($plan))->response()->header('Cache-Control', 'private, no-store');
    }

    private function currentPackages(Request $request)
    {
        $request->validate(['user_id' => 'nullable|integer|min:1']);
        if ($request->filled('user_id')) {
            abort_unless($request->user(), 401, 'Unauthenticated.');
            abort_unless((string) $request->user()->id === (string) $request->input('user_id'), 403, 'User ID must match the authenticated user.');
        }
        if (!$request->user()) return collect();
        $current = $request->user()->subscriptions()->where('status', 'active')->where('payment_status', 1)
                ->where('start_date', '<=', now())
                ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()))
                ->get(['plan_id', 'delivery_type']);
        if (Schema::hasTable('recurring_enrollments') && Schema::hasTable('recurring_payments')) {
            $current = $current->concat($request->user()->activeMagazineEnrollments()->blockingNewCheckout()->get(['plan_id', 'delivery_type']));
        }
        return $current->groupBy('plan_id');
    }

    private function isActive(Plan $plan): bool
    {
        if (array_key_exists('status', $plan->getAttributes())) {
            return (int) $plan->status === 1;
        }

        if (array_key_exists('is_active', $plan->getAttributes())) {
            return (bool) $plan->is_active;
        }

        return true;
    }
}
