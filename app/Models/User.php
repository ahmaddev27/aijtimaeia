<?php

namespace App\Models;

use App\Enums\AccountType;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property AccountType $account_type
 * @property Carbon|null $last_login_at
 * @property Carbon|null $temporary_password_set_at
 * @property Collection<int, Role> $roles
 * @property Collection<int, Permission> $permissions
 */
#[Fillable(['name', 'username', 'email', 'password', 'is_active', 'two_factor_exempt', 'must_change_password', 'temporary_password_set_at', 'governorate_id', 'account_type'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'governorate_account_key'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_exempt' => 'boolean',
            'must_change_password' => 'boolean',
            'temporary_password_set_at' => 'datetime',
            'account_type' => AccountType::class,
            'ui_preferences' => 'array',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** A governorate account lives in the governorate portal and never reaches the main panel. */
    public function isGovernorateAccount(): bool
    {
        return $this->account_type === AccountType::Governorate;
    }

    /**
     * The governorate every portal read and write is bound to.
     *
     * @throws AuthorizationException an account with no governorate reaches nothing
     */
    public function portalGovernorateId(): int
    {
        return $this->governorate_id !== null ? (int) $this->governorate_id : throw new AuthorizationException;
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }
}
