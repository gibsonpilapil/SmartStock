<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Member extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'created_by',
        'slp_id',
        'name',
        'contact_number',
        'barcode',
        'points_balance',
        'credit_balance',
        'total_points_earned',
        'status',
    ];

    protected $casts = [
        'points_balance' => 'integer',
        'credit_balance' => 'decimal:2',
        'total_points_earned' => 'integer',
    ];

    public function pointTransactions()
    {
        return $this->hasMany(MemberPointTransaction::class);
    }

    /**
     * The login User (role = 'Member') linked to this SLP member, if any.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scope members to the store of the given user or current authenticated user.
     *
     * Mirrors Product::scopeForUser, using members.created_by (= the Manager /
     * store-owner id) as the tenant key:
     * - Admin: sees all members (system-wide supervisor).
     * - Manager: sees only members they created (`created_by == manager->id`).
     * - Cashier / Staff: sees only members of their store's manager
     *   (`created_by == cashier->created_by`). An unassigned cashier
     *   (created_by null, e.g. legacy/fixture accounts) sees only
     *   unassigned members (created_by null) — never another store's.
     * - Member: sees only their own member profile.
     * - No resolvable user: fail closed (no members).
     */
    public function scopeForUser($query, $user = null)
    {
        if ($user === null) {
            $user = auth('sanctum')->user()
                ?? (session()->has('user_id') ? User::find(session('user_id')) : auth()->user());
        }

        if (!$user || !isset($user->role)) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->role === 'Admin') {
            return $query;
        }

        if ($user->role === 'Manager') {
            return $query->where('members.created_by', $user->id);
        }

        if (in_array($user->role, ['Cashier', 'Staff'])) {
            if ($user->created_by) {
                return $query->where('members.created_by', $user->created_by);
            }
            return $query->whereNull('members.created_by');
        }

        if ($user->role === 'Member') {
            return $query->where('members.user_id', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Check if this member belongs to the store of the given user.
     */
    public function belongsToStoreOf(User $user): bool
    {
        if ($user->role === 'Admin') {
            return true;
        }

        if ($user->role === 'Manager') {
            return (int) $this->created_by === (int) $user->id;
        }

        if (in_array($user->role, ['Cashier', 'Staff'])) {
            if ($user->created_by === null) {
                // Unassigned cashier: only unassigned members are in scope.
                return $this->created_by === null;
            }
            return (int) $this->created_by === (int) $user->created_by;
        }

        if ($user->role === 'Member') {
            return (int) $this->user_id === (int) $user->id;
        }

        return false;
    }

    /**
     * Convert a sale total (₱) into points earned.
     * Rate: 1 point per ₱1 spent (configurable via loyalty.earn_per_peso).
     */
    public static function pointsForAmount(float $amount): int
    {
        $perPeso = (float) config('loyalty.earn_per_peso', 1);
        return (int) floor($amount * $perPeso);
    }

    /**
     * Convert points into ₱ store credit at redemption.
     * Rate: 100 points = ₱5 (configurable via loyalty.redeem_points / loyalty.redeem_peso).
     */
    public static function creditForPoints(int $points): float
    {
        $pointsPer = (int) config('loyalty.redeem_points', 100);
        $peso = (float) config('loyalty.redeem_peso', 5);
        if ($pointsPer <= 0) {
            return 0;
        }
        return round(($points / $pointsPer) * $peso, 2);
    }
}
