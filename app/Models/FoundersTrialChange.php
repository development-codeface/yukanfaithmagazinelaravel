<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FoundersTrialChange extends Model
{
    protected $guarded = [];
    protected $casts = ['amount_minor' => 'integer'];
}
