<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Place extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            // A decimal column comes back as text on MySQL and as a number on SQLite.
            'latitude' => 'float',
            'longitude' => 'float',
            'is_preset' => 'bool',
            'requires_reservation' => 'bool',
        ];
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
