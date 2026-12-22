<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\Plan;
use App\Models\RecurringEnrollment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class SubscriptionController extends Controller
{
    public function acknowledgePrint(Request $request, Subscription $subscription)
    {
        abort_unless($subscription->print_enabled && $subscription->payment_status, 404);
        if (!$subscription->print_acknowledged_at) {
            $subscription->update(['print_acknowledged_at' => now()]);
        }
        return back()->with('success', 'Print delivery notification acknowledged.');
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'plan_id' => 'nullable|integer|exists:plans,id',
            'status' => 'nullable|in:active,expired,scheduled,inactive',
            'payment_status' => 'nullable|in:0,1',
            'delivery_type' => 'nullable|in:digital,print,both',
            'support' => 'nullable|in:paid,none',
            'review' => 'nullable|in:pending,reviewed',
            'date_field' => 'nullable|in:created_at,start_date,end_date',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d'.($request->filled('date_from') ? '|after_or_equal:date_from' : ''),
            'per_page' => 'nullable|integer|in:15,25,50,100',
            'page' => 'nullable|integer|min:1',
            'recurring_page' => 'nullable|integer|min:1',
        ]);
        $query = Subscription::with(['user', 'plan'])
            ->withSum(['upgrades as upgrade_amount_minor' => fn ($q) => $q->where('status', 'paid')], 'amount_minor');
        if ($search = trim($filters['search'] ?? '')) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', fn ($user) => $user->where(fn ($u) => $u->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
                    ->orWhere('transaction_id', 'like', '%'.$search.'%');
                if (ctype_digit($search)) $q->orWhere('id', $search);
            });
        }
        foreach (['plan_id', 'payment_status', 'delivery_type'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') $query->where($field, $filters[$field]);
        }
        $now = now();
        switch ($filters['status'] ?? '') {
            case 'active':
                $query->whereIn('status', ['active', '1'])->where('payment_status', 1)->where('start_date', '<=', $now)
                    ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $now));
                break;
            case 'expired': $query->where('end_date', '<', $now); break;
            case 'scheduled': $query->whereIn('status', ['active', '1'])->where('payment_status', 1)->where('start_date', '>', $now); break;
            case 'inactive': $query->where(fn ($q) => $q->whereNotIn('status', ['active', '1'])->orWhereNull('status')); break;
        }
        if (($filters['support'] ?? '') === 'paid') $query->where('payment_status', 1)->where('support_amount', '>', 0);
        if (($filters['support'] ?? '') === 'none') $query->where(fn ($q) => $q->whereNull('support_amount')->orWhere('support_amount', '<=', 0));
        if (!empty($filters['review'])) {
            $query->where('print_enabled', true)->where('payment_status', 1);
            ($filters['review'] === 'reviewed') ? $query->whereNotNull('print_acknowledged_at') : $query->whereNull('print_acknowledged_at');
        }
        $dateField = $filters['date_field'] ?? 'created_at';
        if (!empty($filters['date_from'])) $query->where($dateField, '>=', $filters['date_from'].' 00:00:00');
        if (!empty($filters['date_to'])) $query->where($dateField, '<', \Carbon\Carbon::parse($filters['date_to'])->addDay()->startOfDay());
        $subscriptions = $query->latest('id')->paginate($filters['per_page'] ?? 25)->withQueryString();
        $plans = Plan::orderBy('name')->get(['id', 'name']);

        $recurringSubscriptions = null;
        if (Schema::hasTable('recurring_enrollments') && Schema::hasTable('recurring_payments')) {
            $recurring = RecurringEnrollment::with(['user', 'plan'])->withCount('payments');
            if ($search = trim($filters['search'] ?? '')) {
                $recurring->where(function ($q) use ($search) {
                    $q->whereHas('user', fn ($user) => $user->where(fn ($u) => $u->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
                        ->orWhere('stripe_subscription_id', 'like', '%'.$search.'%')
                        ->orWhere('stripe_checkout_session_id', 'like', '%'.$search.'%')
                        ->orWhereHas('payments', fn ($payment) => $payment->where('stripe_invoice_id', 'like', '%'.$search.'%'));
                    if (ctype_digit($search)) $q->orWhere('id', $search);
                });
            }
            foreach (['plan_id', 'delivery_type'] as $field) {
                if (isset($filters[$field]) && $filters[$field] !== '') $recurring->where($field, $filters[$field]);
            }
            if (($filters['payment_status'] ?? '') === '1') $recurring->has('payments');
            if (($filters['payment_status'] ?? '') === '0') $recurring->doesntHave('payments');
            if (($filters['support'] ?? '') === 'paid') $recurring->where('kind', 'founders')->has('payments');
            if (($filters['support'] ?? '') === 'none') $recurring->where('kind', '!=', 'founders');
            if (!empty($filters['review'])) $recurring->whereRaw('1 = 0'); // Delivery review applies to legacy subscriptions only.
            switch ($filters['status'] ?? '') {
                case 'active':
                    $recurring->whereIn('status', ['trialing', 'active', 'past_due', 'prepaid', 'canceled'])
                        ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                        ->where(fn ($q) => $q->where('period_ends_at', '>=', $now)->orWhere(fn ($trial) => $trial->where('status', 'trialing')->where('trial_ends_at', '>=', $now)));
                    break;
                case 'expired': $recurring->where('period_ends_at', '<', $now); break;
                case 'scheduled': $recurring->where('starts_at', '>', $now); break;
                case 'inactive': $recurring->whereIn('status', ['pending', 'unpaid', 'incomplete', 'canceled']); break;
            }
            $recurringDateField = ['created_at' => 'created_at', 'start_date' => 'starts_at', 'end_date' => 'period_ends_at'][$dateField];
            if (!empty($filters['date_from'])) $recurring->where($recurringDateField, '>=', $filters['date_from'].' 00:00:00');
            if (!empty($filters['date_to'])) $recurring->where($recurringDateField, '<', \Carbon\Carbon::parse($filters['date_to'])->addDay()->startOfDay());
            $recurringSubscriptions = $recurring->latest('id')->paginate($filters['per_page'] ?? 25, ['*'], 'recurring_page')->withQueryString();
        }

        return view('admin.subscriptions.index', compact('subscriptions', 'recurringSubscriptions', 'plans', 'filters'));
    }
}
