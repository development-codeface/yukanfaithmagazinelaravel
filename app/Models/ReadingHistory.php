<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ReadingHistory extends Model
{
    public $timestamps = false;
    protected $fillable = ['user_id', 'readable_type', 'readable_id', 'last_read_at', 'progress_percent', 'reading_seconds'];
    protected $casts = ['last_read_at' => 'datetime', 'progress_percent' => 'integer', 'reading_seconds' => 'integer'];
    protected $dateFormat = 'Y-m-d H:i:s.u';
    public function readable() { return $this->morphTo(); }
}
