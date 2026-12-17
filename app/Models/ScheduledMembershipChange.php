<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduledMembershipChange extends Model
{
    protected $fillable = ['source_enrollment_id', 'target_enrollment_id', 'status', 'starts_at'];
    protected $casts = ['starts_at' => 'datetime'];
    public function source() { return $this->belongsTo(RecurringEnrollment::class, 'source_enrollment_id'); }
    public function target() { return $this->belongsTo(RecurringEnrollment::class, 'target_enrollment_id'); }
}
