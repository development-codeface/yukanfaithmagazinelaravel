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

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }
}
