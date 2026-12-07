<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
    /** @use HasFactory<UserFactory> */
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

    /** @return BelongsToMany<Group, $this, GroupUser> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->using(GroupUser::class)->withPivot('role');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_admin || $this->groups()->exists();
    }

    public function isCurator(): bool
    {
        return $this->groups()->wherePivot('role', 'curator')->exists();
    }

    /**
     * The groups the user may write to: every group for an administrator or
     * curator, otherwise the groups they belong to. Null means all of them.
     *
     * @return array<int, int>|null
     */
    public function writableGroupIds(): ?array
    {
        if ($this->is_admin || $this->isCurator()) {
            return null;
        }

        // SQLite hands the ids back as integers, so the cast only matters on a driver that returns text.
        // @pest-mutate-ignore: RemoveIntegerCast
        return $this->groups()->pluck('groups.id')->map(fn ($id): int => (int) $id)->all();
    }

    /** Whether the user may publish an event in the given group. */
    public function canPublishIn(?int $groupId): bool
    {
        if ($this->is_admin || $this->isCurator()) {
            return true;
        }

        return in_array($this->groups()->where('groups.id', $groupId)->first()?->pivot->role, ['publisher', 'admin'], true);
    }

    /** Whether the user holds any role in the given group. */
    public function isMemberOf(?int $groupId): bool
    {
        return $groupId !== null && $this->groups()->where('groups.id', $groupId)->exists();
    }
}
