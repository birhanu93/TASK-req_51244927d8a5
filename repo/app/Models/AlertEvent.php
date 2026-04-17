<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertEvent extends Model
{
    protected $fillable = ['rule','severity','message','context','triggered_at'];
    protected function casts(): array
    {
        return ['context' => 'array', 'triggered_at' => 'datetime'];
    }
}
