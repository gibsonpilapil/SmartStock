<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasApiTokens, SoftDeletes;

    protected $fillable = [
        'name', 'store_name', 'email', 'password', 'phone', 'role', 'status', 'avatar', 'created_by',
        'must_change_password', 'password_reset_version', 'preferences',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'password_reset_version',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_reset_version' => 'integer',
            'preferences' => 'array',
        ];
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function createdUsers()
    {
        return $this->hasMany(User::class, 'created_by');
    }

    public function createdMembers()
    {
        return $this->hasMany(Member::class, 'created_by');
    }

    /**
     * SLP member profile for users with role = 'Member' (nullable).
     */
    public function member()
    {
        return $this->hasOne(Member::class);
    }

    public function pushTokens()
    {
        return $this->hasMany(PushToken::class)->where('is_active', true);
    }

    /**
     * Get the ID of the Manager/Store owner this user belongs to.
     * For Manager: their own id.
     * For Cashier/Staff/Member: their created_by id.
     * For Admin: null (global supervisor).
     */
    public function getStoreOwnerId(): ?int
    {
        if ($this->role === 'Admin') {
            return null;
        }
        if ($this->role === 'Manager') {
            return $this->id;
        }
        return $this->created_by ?? $this->id;
    }

    /**
     * Resolve effective store name.
     * - Manager: their own store_name or fallback.
     * - Cashier/Staff: their creator manager's store_name or fallback.
     * - Admin: 'SmartStock Central'.
     */
    public function getStoreName(): string
    {
        if ($this->role === 'Admin') {
            return $this->store_name ?: 'SmartStock Central';
        }
        if ($this->role === 'Manager') {
            return $this->store_name ?: 'SmartStock';
        }
        if ($this->created_by && $this->creator) {
            return $this->creator->store_name ?: 'SmartStock';
        }
        return $this->store_name ?: 'SmartStock';
    }

    /**
     * Expo channel reads this to know which push token(s) to hit.
     * Returns all active tokens for the user.
     */
    public function routeNotificationForExpo()
    {
        return $this->pushTokens()->where('is_active', true)->pluck('token')->toArray();
    }
}