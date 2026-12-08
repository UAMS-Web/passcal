<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read Group $group its foreign key is not nullable
 * @property list<array{start: string, end?: string|null}>|null $rdates the dates of a recurrence by date
 * @property list<string>|null $exdates the dates a recurrence by rule skips
 * @property array{checked_at: string, passed: bool, failures: list<array{check: string, criterion: string, message: string}>}|null $a11y_report the last accessibility check, from `CheckResult::toReport()`
 */
class Event extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_all_day' => 'bool',
            'is_multi_day' => 'bool',
            'is_online' => 'bool',
            'is_starred' => 'bool',
            'is_canceled' => 'bool',
            'has_registration' => 'bool',
            'has_wait_list' => 'bool',
            'rrule_verified' => 'bool',
            'rdates' => 'array',
            'exdates' => 'array',
            'a11y_report' => 'array',
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return HasMany<EventInstance, $this> */
    public function instances(): HasMany
    {
        return $this->hasMany(EventInstance::class);
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /** @return BelongsToMany<EventType, $this> */
    public function types(): BelongsToMany
    {
        return $this->belongsToMany(EventType::class);
    }

    /** @return BelongsToMany<Image, $this, EventImage> */
    public function images(): BelongsToMany
    {
        return $this->belongsToMany(Image::class)->using(EventImage::class)->withPivot('position')->orderByPivot('position');
    }

    /** @return HasMany<Registration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /** @return HasMany<EventSuggestion, $this> */
    public function suggestions(): HasMany
    {
        return $this->hasMany(EventSuggestion::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function origin(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origin_event_id');
    }

    /** @return HasMany<Event, $this> */
    public function linkedCopies(): HasMany
    {
        return $this->hasMany(self::class, 'origin_event_id');
    }

    public function isRecurring(): bool
    {
        return $this->recurrence !== 'none';
    }
}
