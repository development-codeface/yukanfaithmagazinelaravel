<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrepaidMagazineChange extends Model
{
    protected $guarded = [];

    protected $casts = [
        'amount_minor' => 'integer', 'checkout_attempt' => 'integer',
        'starts_at' => 'datetime', 'ends_at' => 'datetime', 'delivery_address' => 'array',
    ];
}
