<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Core\Department;
use Database\Factories\UserFactory;
use Iankibet\Shbackend\App\Repositories\RoleRepository;
use Iankibet\Shbackend\App\Traits\HasShPermission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'phone', 'role', 'department_id', 'password', 'google_id', 'email_verified_at'])]
#[Hidden(['password', 'remember_token', 'google_id'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable;

    use HasShPermission {
        isAllowedTo as private hasBasePermission;
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function independentReviewer(): HasOne
    {
        return $this->hasOne(EthicsReviewer::class, 'accepted_by');
    }

    public function isAllowedTo($slug): bool
    {
        return $this->hasBasePermission($slug)
            || ($slug === 'ethics.review' && $this->independentReviewer()->exists());
    }

    public function withResolvedPermissions(): static
    {
        $permissions = RoleRepository::isDepartmentScopedUser($this)
            ? RoleRepository::getDepartmentPermissions($this->department_id)
            : RoleRepository::getRolePermissions($this->role);

        if (! in_array('ethics.review', $permissions, true) && $this->independentReviewer()->exists()) {
            $permissions[] = 'ethics.review';
        }

        $this->setAttribute('permissions', array_values(array_unique($permissions)));

        return $this;
    }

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
        ];
    }
}
