<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnualMagazineUpgrade extends Model
{
    protected $guarded = [];
    public function enrollment() { return $this->belongsTo(RecurringEnrollment::class, 'enrollment_id'); }
    protected $casts = ['delivery_address' => 'array', 'period_end' => 'datetime', 'checkout_expires_at' => 'datetime', 'amount_minor' => 'integer', 'target_amount_minor' => 'integer'];
}
