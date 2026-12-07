<?php

declare(strict_types=1);

// cspell:ignore waitlisted

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationArchive extends Model
{
    // A test checks this, but the run reports no covered line for a property initializer.
    // @pest-mutate-ignore: FalseToTrue
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_cancelled' => 'bool',
            'is_waitlisted' => 'bool',
            'registered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
