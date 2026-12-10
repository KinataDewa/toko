<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HeldOrder extends Model
{
    protected $fillable = ['user_id', 'label', 'gro_mode', 'items'];

    protected $casts = [
        'items' => 'array',
        'gro_mode' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}