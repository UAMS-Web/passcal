<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function instances(): HasMany
    {
        return $this->hasMany(EventInstance::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function types(): BelongsToMany
    {
        return $this->belongsToMany(EventType::class);
    }

    public function images(): BelongsToMany
    {
        return $this->belongsToMany(Image::class)->withPivot('position')->orderByPivot('position');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(EventSuggestion::class);
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origin_event_id');
    }

    public function linkedCopies(): HasMany
    {
        return $this->hasMany(self::class, 'origin_event_id');
    }

    public function isRecurring(): bool
    {
        return $this->recurrence !== 'none';
    }
}
