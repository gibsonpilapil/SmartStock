<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'name', 'category_id', 'quantity', 'unit_price',
        'unit', 'max_stock', 'min_stock', 'status', 'expiry_date', 'barcode',
        'user_id', 'last_notified_at',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'expiry_date' => 'date',
        'last_notified_at' => 'datetime',
    ];

    // total_price added: Products/Show reads product.total_price, and
    // without the append it serialized as undefined → ₱NaN on the page.
    protected $appends = ['expiry_status', 'days_to_expiry', 'total_price'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    // Compute and assign status based on quantity WITHOUT persisting.
    // Callers are responsible for calling ->save() (typically within a transaction).
    public function updateStatus()
    {
        if ($this->quantity == 0) {
            $this->status = 'out';
        } elseif ($this->min_stock && $this->quantity <= $this->min_stock) {
            $this->status = 'low';
        } elseif ($this->max_stock && $this->quantity <= ($this->max_stock * 0.5)) {
            $this->status = 'medium';
        } else {
            $this->status = 'high';
        }
        return $this;
    }

    /**
     * Expiry state: none | ok | expiring_soon (within 7 days) | expired
     */
    public function getExpiryStatusAttribute(): string
    {
        if (!$this->expiry_date) {
            return 'none';
        }

        $days = (int) round(now()->startOfDay()->diffInDays($this->expiry_date->copy()->startOfDay()));

        if ($days < 0) {
            return 'expired';
        }

        if ($days <= 7) {
            return 'expiring_soon';
        }

        return 'ok';
    }

    public function getTotalPriceAttribute()
    {
        return $this->quantity * $this->unit_price;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope products to the store of the given user or current authenticated user.
     *
     * Scoping Rules:
     * - Admin: sees all products (system-wide supervisor).
     * - Manager: sees only their store's products (`user_id == manager->id`).
     * - Cashier / Staff: sees only products of their store's manager
     *   (`user_id == cashier->created_by`); an unassigned cashier
     *   (created_by null, e.g. legacy/fixture accounts) resolves to their
     *   own id via getStoreOwnerId() — never another store's products.
     * - Member: sees products of their store's manager (`user_id == member->created_by`).
     * - No resolvable user: fail closed (no products), exactly like
     *   Member::scopeForUser. This scope previously returned the UNSCOPED
     *   query in three branches (no user, unassigned Cashier/Staff,
     *   Member without a creator), silently exposing every store's
     *   catalog to any actor whose store could not be resolved.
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

        $ownerId = $user->getStoreOwnerId();
        if ($ownerId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('products.user_id', $ownerId);
    }

    /**
     * Check if this product belongs to the store of the given user.
     */
    public function belongsToStoreOf(User $user): bool
    {
        if ($user->role === 'Admin') {
            return true;
        }

        // Unassigned products (user_id null, e.g. left behind by a deleted
        // Manager account) are Admin-only — previously every store could
        // manage them.
        if ($this->user_id === null) {
            return false;
        }

        if (in_array($user->role, ['Cashier', 'Staff'])) {
            if ($user->created_by === null) {
                // Unassigned staff have no store, so they own nothing in
                // any store. This branch previously returned true for
                // EVERY product, letting a legacy unassigned account act
                // on other stores' stock.
                return false;
            }
            return (int) $this->user_id === (int) $user->created_by || (int) $this->user_id === (int) $user->id;
        }

        if ($user->role === 'Manager') {
            return (int) $this->user_id === (int) $user->id;
        }

        if ($user->role === 'Member' && $user->created_by) {
            return (int) $this->user_id === (int) $user->created_by;
        }

        // Fail closed: Member accounts without a creator and any
        // unrecognized role own nothing (previously fell through to true).
        return false;
    }

    /**
     * Ensure empty string barcode is always converted to null
     * to avoid MySQL unique index collisions on empty strings.
     */
    public function setBarcodeAttribute($value): void
    {
        $trimmed = is_string($value) ? trim($value) : $value;
        $this->attributes['barcode'] = !empty($trimmed) ? $trimmed : null;
    }

    /**
     * Days remaining until expiry (negative = expired).
     * Computed dynamically so it's always accurate regardless
     * of which controller or service instantiates the model.
     */
    public function getDaysToExpiryAttribute(): ?int
    {
        if (! $this->expiry_date) {
            return null;
        }

        return (int) round(
            now()->startOfDay()->diffInDays($this->expiry_date->copy()->startOfDay())
        );
    }
}
