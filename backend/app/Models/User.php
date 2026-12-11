<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
        'contact_number',
        'address',
        'created_by',
        'locale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return in_array('admin', \App\Support\Permissions::rolesOf($this), true);
    }

    public function isStaff(): bool
    {
        $roles = \App\Support\Permissions::rolesOf($this);
        return \App\Support\Permissions::isBackOffice($roles) && !in_array('admin', $roles, true);
    }

    public function isResident(): bool
    {
        return \App\Support\Permissions::can($this, 'resident.services');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resident()
    {
        return $this->hasOne(\App\Models\Resident::class);
    }

    public function household(): HasOne
    {
        return $this->hasOne(Household::class);
    }
}
