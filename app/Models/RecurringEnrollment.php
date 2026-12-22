<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringEnrollment extends Model
{
    protected $fillable = [
        'user_id', 'plan_id', 'kind', 'interval', 'delivery_type', 'delivery_address',
        'amount_minor', 'currency', 'status', 'stripe_checkout_session_id',
        'stripe_subscription_id', 'stripe_schedule_id', 'checkout_attempt', 'starts_at', 'trial_ends_at', 'period_ends_at', 'cancel_requested',
    ];

    protected $casts = [
        'delivery_address' => 'array', 'amount_minor' => 'integer', 'checkout_attempt' => 'integer',
        'starts_at' => 'datetime', 'trial_ends_at' => 'datetime', 'period_ends_at' => 'datetime', 'cancel_requested' => 'boolean',
    ];

    public function scopeBlockingNewCheckout($query)
    {
        return $query->where(function ($query) {
            $query->where(fn ($active) => $active->where('cancel_requested', false)
                ->where(fn ($states) => $states->whereIn('status', ['pending', 'trialing', 'active', 'past_due', 'unpaid', 'incomplete'])
                    ->orWhere(fn ($prepaid) => $prepaid->where('status', 'prepaid')->where('period_ends_at', '>', now()))))
                ->orWhere(fn ($canceled) => $canceled->where('cancel_requested', true)
                    // A confirmed canceled, unpaid trial can be replaced immediately.
                    // Keep paid periods and any cancellation still in progress blocking checkout.
                    ->where(fn ($trial) => $trial->where('status', '!=', 'canceled')
                        ->orWhereNull('trial_ends_at')->orWhere('trial_ends_at', '<=', now())
                        ->orWhereExists(fn ($payments) => $payments->selectRaw('1')->from('recurring_payments')
                            ->whereColumn('recurring_payments.recurring_enrollment_id', 'recurring_enrollments.id')
                            ->where('recurring_payments.amount_minor', '>', 0)))
                    ->where(fn ($period) => $period->where('trial_ends_at', '>', now())->orWhere('period_ends_at', '>', now())
                        ->orWhere(fn ($unknown) => $unknown->whereNotNull('stripe_subscription_id')->whereNull('period_ends_at')
                            ->whereIn('status', ['trialing', 'active', 'past_due', 'unpaid', 'incomplete']))));
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments()
    {
        return $this->hasMany(RecurringPayment::class, 'recurring_enrollment_id');
    }
}
