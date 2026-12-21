<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Modules\Order\Models\Cart;
use App\Modules\Order\Models\Order;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    // Kolom role sengaja tidak masuk $fillable untuk mencegah mass assignment (OWASP API3).
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function hasRole(string|UserRole ...$roles): bool
    {
        $roleValue = $this->role instanceof UserRole ? $this->role->value : (string) $this->role;

        foreach ($roles as $role) {
            $target = $role instanceof UserRole ? $role->value : $role;
            if ($roleValue === $target) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kemampuan token Sanctum sesuai peran (prinsip least privilege).
     *
     * @return list<string>
     */
    public function tokenAbilities(): array
    {
        return match ($this->role) {
            UserRole::Superadmin => ['*'],
            UserRole::UmkmAdmin => [
                'stores:read',
                'stores:write',
                'products:write',
                'stocks:write',
                'orders:read',
                'orders:write',
            ],
            default => [
                'cart:write',
                'addresses:write',
                'orders:read',
                'orders:write',
            ],
        };
    }

    public function isSuperadmin(): bool
    {
        return $this->role === UserRole::Superadmin;
    }

    public function isUmkmAdmin(): bool
    {
        return $this->role === UserRole::UmkmAdmin;
    }

    public function isCustomer(): bool
    {
        return $this->role === UserRole::Customer;
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class, 'owner_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }
}
