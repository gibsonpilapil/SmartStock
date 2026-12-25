<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PushToken extends Model
{
    protected $fillable = [
        'user_id', 'token', 'device_type', 'device_name', 'is_active',
    ];

    /**
     * The full Expo push token is a credential — anyone holding it can
     * push to the device via Expo's API — so it never serializes. The
     * Settings device list identifies devices by token_preview instead.
     */
    protected $hidden = [
        'token',
    ];

    protected $appends = [
        'token_preview',
    ];

    public function getTokenPreviewAttribute(): string
    {
        if (!$this->token) {
            return 'N/A';
        }

        return substr($this->token, 0, 24) . '...';
    }

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
