<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// A test pins this list, but the run reports no covered line for a class attribute.
// @pest-mutate-ignore: RemoveArrayItem
#[Fillable(['name', 'username', 'email', 'password', 'is_admin', 'lw_id'])]
// A test pins this list, but the run reports no covered line for a class attribute.
// @pest-mutate-ignore: RemoveArrayItem
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    use HasFactory;
    use Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'bool',
        ];
    }

    public function groups()
    {
        return $this->belongsToMany(Group::class)->withPivot('role');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_admin || $this->groups()->exists();
    }

    public function isCurator(): bool
    {
        return $this->groups()->wherePivot('role', 'curator')->exists();
    }

    /** Whether the user holds any role in the given group. */
    public function isMemberOf(?int $groupId): bool
    {
        return $groupId !== null && $this->groups()->where('groups.id', $groupId)->exists();
    }
}
