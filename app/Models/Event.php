<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'venue', 'date', 'capacity', 'price', 'poster_image', 'is_published', 'created_by'])]
class Event extends Model
{
    public function casts(): array
    {
        return [
            'date' => 'datetime',
            'capacity' => 'integer',
            'price' => 'decimal:2',
            'is_published' => 'boolean',
        ];
    }
}
