<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FoundersCircleSetting extends Model
{
    protected $fillable = ['monthly_amount_minor', 'annual_amount_minor', 'is_active'];
    protected $casts = ['monthly_amount_minor' => 'integer', 'annual_amount_minor' => 'integer', 'is_active' => 'boolean'];
}
