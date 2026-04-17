<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class RecFeedback extends Model
{
    use BelongsToTenant;

    protected $table = 'rec_feedback';
    protected $fillable = ['tenant_id','user_id','project_id','event','weight'];
}
