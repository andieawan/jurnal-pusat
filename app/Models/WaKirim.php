<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaKirim extends Model
{
    protected $table = 'wa_kirim';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['student_id' => 'integer', 'class_id' => 'integer', 'percobaan' => 'integer', 'oleh' => 'integer'];
}
