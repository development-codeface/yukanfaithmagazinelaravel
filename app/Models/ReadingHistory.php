<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ReadingHistory extends Model
{
    public $timestamps = false;
    protected $fillable = ['user_id', 'readable_type', 'readable_id', 'last_read_at'];
    protected $casts = ['last_read_at' => 'datetime'];
    protected $dateFormat = 'Y-m-d H:i:s.u';
    public function readable() { return $this->morphTo(); }
}
