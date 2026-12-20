<?php

namespace App\Models;

use App\Domain\Access;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property bool $active
 * @property list<string> $roles
 */
#[Fillable(['name', 'email', 'password', 'roles', 'active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar
{
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'roles' => 'array', 'active' => 'boolean'];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->active;
    }

    public function canDo(string $permission): bool
    {
        return Access::allows($this, $permission);
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return asset('avatar.svg');
    }
}
