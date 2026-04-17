<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    protected $fillable = ['slug','name','is_active','settings'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'settings' => 'array',
        ];
    }

    public function recommendationsEnabled(): bool
    {
        return (bool) data_get($this->settings, 'recommender_enabled', true);
    }
}
