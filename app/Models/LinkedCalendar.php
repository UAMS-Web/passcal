<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Group $group its foreign key is not nullable
 * @property array{calendar_id?: string, ...<string, mixed>}|null $sync_state what the provider keeps between syncs
 */
class LinkedCalendar extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'defaults' => 'array',
            'sync_state' => 'array',
            'last_refreshed_at' => 'datetime',
            'is_active' => 'bool',
        ];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
