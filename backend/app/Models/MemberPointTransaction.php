<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MemberPointTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_id',
        'type',
        'points',
        'value',
        'reference',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'points' => 'integer',
        'value' => 'decimal:2',
    ];

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
