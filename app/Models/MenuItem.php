<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuItem extends Model
{
    protected $fillable = ['category', 'name', 'description', 'price_cents', 'available'];

    protected function casts(): array
    {
        return ['available' => 'boolean', 'price_cents' => 'integer'];
    }
}
