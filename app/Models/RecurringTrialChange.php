<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringTrialChange extends Model
{
    protected $fillable = ['recurring_enrollment_id', 'plan_id', 'plan_name', 'interval', 'delivery_type', 'delivery_address', 'amount_minor', 'status'];

    protected $casts = ['delivery_address' => 'array', 'amount_minor' => 'integer'];
}
