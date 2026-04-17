<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfigChange extends Model
{
    protected $fillable = ['user_id','config_key','old_value','new_value','trace_id'];
}
