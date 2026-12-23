<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name',
    'priority',
    'response_time_minutes',
    'resolution_time_minutes',
    'warning_threshold_percent',
    'is_active',
])]
class SlaPolicy extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'response_time_minutes' => 'integer',
            'resolution_time_minutes' => 'integer',
            'warning_threshold_percent' => 'integer',
        ];
    }
}