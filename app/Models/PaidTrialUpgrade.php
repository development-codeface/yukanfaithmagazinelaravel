<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaidTrialUpgrade extends Model
{
    protected $guarded = [];
    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'trial_ends_at' => 'datetime',
        'delivery_address' => 'array', 'original_phases' => 'array'];
}
