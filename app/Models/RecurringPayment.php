<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringPayment extends Model
{
    protected $fillable = ['recurring_enrollment_id', 'stripe_invoice_id', 'amount_minor', 'currency', 'paid_at'];
    protected $casts = ['amount_minor' => 'integer', 'paid_at' => 'datetime'];

    public function enrollment()
    {
        return $this->belongsTo(RecurringEnrollment::class, 'recurring_enrollment_id');
    }
}
