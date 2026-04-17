<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Metric extends Model
{
    protected $fillable = ['name','tags','value','recorded_at'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'value' => 'double'];
    }
}
