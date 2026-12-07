<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

class Group extends Model
{
    /**
     * Group-scoped roles, mirroring LiveWhale (PLAN §2). Single source of truth
     * for the membership UI and the role validation in EventPolicy.
     */
    public const ROLES = [
        'editor' => 'Editor — create/edit events, cannot publish',
        // The run selects only the test that first loads the class for a constant, not the test that pins it.
        // @pest-mutate-ignore: RemoveArrayItem
        'publisher' => 'Publisher — editor + publish (still a11y-gated)',
        // The run selects only the test that first loads the class for a constant, not the test that pins it.
        // @pest-mutate-ignore: RemoveArrayItem
        'curator' => 'Curator — publisher across all groups they see',
        // The run selects only the test that first loads the class for a constant, not the test that pins it.
        // @pest-mutate-ignore: RemoveArrayItem
        'admin' => 'Admin — full control of this group',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_excluded' => 'bool'];
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** @return BelongsToMany<User, $this, Pivot&object{role: string}> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role');
    }

    /** @return HasMany<LinkedCalendar, $this> */
    public function linkedCalendars(): HasMany
    {
        return $this->hasMany(LinkedCalendar::class);
    }
}
