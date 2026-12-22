<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Plan;
use App\Models\FoundersCircleSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PlanController extends Controller
{
    public function index()
    {
        $allPlans = Plan::where('status', 1)->latest()->get();
        $allPlans = $allPlans->filter(fn ($plan) => $plan->offering_key !== null);
        $plans = $allPlans->filter(fn ($plan) => $allPlans->where('offering_key', $plan->offering_key)->min('id') === $plan->id);
        $foundersSetting = Schema::hasTable('founders_circle_settings') ? FoundersCircleSetting::find(1) : null;
        return view('admin.plans.index', compact('plans', 'foundersSetting'));
    }



    public function create()
    {
        return view('admin.plans.offering');
    }

    public function store(Request $request)
    {
        $this->saveOffering($request);
        return redirect()->route('admin.plans.index')->with('success', 'Plan created successfully.');
    }

    public function edit($id)
    {
        $plan = Plan::findOrFail($id);
        abort_unless($plan->offering_key, 404);
        $periods = Plan::where('offering_key', $plan->offering_key)->get()->keyBy('duration_type');
        return view('admin.plans.offering', compact('plan', 'periods'));
    }

    public function update(Request $request, $id)
    {
        $this->saveOffering($request, Plan::findOrFail($id));
        return redirect()->route('admin.plans.index')->with('success', 'Plan updated successfully.');
    }

    // Status Change
    public function changeStatus($id)
    {
        $plan = Plan::findOrFail($id);

        $status = $plan->status == 1 ? 0 : 1;
        if ($plan->offering_key) {
            $attributes = ['status' => $status];
            if (Schema::hasColumn('plans', 'is_active')) $attributes['is_active'] = $status;
            Plan::where('offering_key', $plan->offering_key)->update($attributes);
        } else {
            $plan->status = $status;
            $plan->save();
        }

        return redirect()->back()->with('success', 'Plan status updated successfully.');
    }

    public function destroy($id)
    {
        $plan = Plan::findOrFail($id);
        abort_if($plan->isTrial(), 422, 'The trial package cannot be deleted. Disable it or edit its conversion package instead.');
        if ($plan->offering_key) {
            $attributes = ['status' => 0];
            if (Schema::hasColumn('plans', 'is_active')) $attributes['is_active'] = 0;
            Plan::where('offering_key', $plan->offering_key)->update($attributes);
            return redirect()->back()->with('success', 'Plan deactivated.');
        }
        $plan->delete();

        return redirect()->back()->with('success', 'Plan deleted successfully.');
    }

    private function saveOffering(Request $request, ?Plan $existing = null): void
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'format' => 'required|in:digital,both',
            'monthly_price' => 'required|numeric|gt:0|max:99999999.99|decimal:0,2',
            'annual_price' => 'required|numeric|gt:0|max:99999999.99|decimal:0,2',
            'description' => 'nullable|string|max:10000',
            'status' => 'required|in:0,1',
        ]);
        abort_if($existing && !$existing->offering_key, 422);
        $key = $existing?->offering_key ?? (string) Str::uuid();
        DB::transaction(function () use ($data, $key) {
            foreach (['months' => 'monthly_price', 'years' => 'annual_price'] as $period => $field) {
                $price = $data[$field];
                $type = $data['format'];
                $payload = [
                    'name' => $data['name'], 'duration' => 1, 'duration_type' => $period,
                    'price' => $price, 'digital_price' => $type === 'digital' ? $price : null,
                    'both_price' => $type === 'both' ? $price : null,
                    'print_enabled' => $type === 'both', 'support_amount' => 0,
                    'description' => strip_tags($data['description'] ?? ''),
                    'format_content' => [$type => ['description' => $data['description'] ?? '']],
                    'status' => (int) $data['status'],
                ];
                if (Schema::hasColumn('plans', 'duration_days')) $payload['duration_days'] = $period === 'months' ? 30 : 365;
                if (Schema::hasColumn('plans', 'is_active')) $payload['is_active'] = (int) $data['status'];
                Plan::updateOrCreate(['offering_key' => $key, 'duration_type' => $period], $payload);
            }
        });
    }

}
