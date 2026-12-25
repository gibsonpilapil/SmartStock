<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogger;
use App\Models\Category;
use App\Models\Member;
use App\Models\MemberPointTransaction;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Transaction;
use App\Notifications\MemberPurchaseNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class POSController extends Controller
{
    /**
     * Display the dedicated full POS interface.
     */
    public function index(Request $request)
    {
        $userId = \App\Helpers\ActivityLogger::currentUserId($request);
        $user = session('user_name') ?? (auth()->user()?->name ?? 'Cashier');
        $userRole = session('user_role') ?? (auth()->user()?->role ?? 'Cashier');
        $currentUser = auth('sanctum')->user()
            ?? ($userId ? \App\Models\User::find($userId) : null);

        $products = Product::forUser($currentUser)
            ->with('category')
            ->orderBy('name')
            ->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'category_id' => $p->category_id,
                    'category_name' => $p->category ? $p->category->name : 'Uncategorized',
                    'quantity' => (int) $p->quantity,
                    'unit_price' => (float) $p->unit_price,
                    'unit' => $p->unit,
                    'barcode' => $p->barcode,
                    'status' => $p->status,
                    'min_stock' => $p->min_stock,
                    'expiry_status' => $p->expiry_status,
                ];
            });

        $categories = Category::orderBy('name')->get(['id', 'name']);

        // Today's cashier shift totals
        $shiftSales = Sale::where('user_id', $userId)
            ->whereDate('created_at', today())
            ->where('status', 'completed')
            ->get();

        $shiftGross = (float) $shiftSales->sum('total_amount');
        $shiftInvoices = $shiftSales->count();

        return Inertia::render('POS/Index', [
            'products' => $products,
            'categories' => $categories,
            'cashier' => [
                'id' => $userId,
                'name' => $user,
                'role' => $userRole,
                'store_name' => $currentUser ? $currentUser->getStoreName() : 'SmartStock',
            ],
            'shiftMetrics' => [
                'grossRevenue' => $shiftGross,
                'invoicesCount' => $shiftInvoices,
            ],
        ]);
    }

    /**
     * Process multi-item POS checkout transaction atomically.
     */
    public function checkout(Request $request)
    {
        // Least privilege: only Cashier may process POS sales.
        // Manager supervises (views sales history, reports) but does not ring up transactions.
        $actorRole = session('user_role') ?? (auth('sanctum')->user()?->role ?? null);
        if (!in_array($actorRole, ['Cashier'])) {
            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Access denied. Only Cashiers can process POS sales.'
                ], 403);
            }
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Only Cashiers can process POS sales.']);
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'payment_method' => 'required|string|in:cash,gcash,maya,card',
            'payment_reference' => 'nullable|string|max:100',
            'discount_type' => 'nullable|string|in:none,percentage,fixed,senior_pwd',
            'discount_rate' => [
                'nullable',
                'numeric',
                'min:0',
                // A percentage discount above 100% would zero out the sale
                // while still deducting stock — reject it outright. (The
                // fixed branch was already capped; percentage was not.)
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->input('discount_type') === 'percentage' && $value !== null && (float) $value > 100) {
                        $fail('The discount rate may not exceed 100 for percentage discounts.');
                    }
                },
            ],
            // Senior/PWD discount (PR A step 2): the 20% statutory
            // discount is only lawful with the customer's name AND ID
            // number recorded on the sale. Both mobile checkout flows
            // now collect them; the server refuses a senior_pwd
            // checkout without them rather than recording an
            // undocumented discount.
            'customer_name' => 'required_if:discount_type,senior_pwd|nullable|string|max:150',
            'customer_id_no' => 'required_if:discount_type,senior_pwd|nullable|string|max:100',
            'amount_tendered' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'member_id' => 'nullable|integer|exists:members,id',
        ]);

        // Merge duplicate product lines into one line per product. The
        // stock check inside the transaction reads each product's quantity
        // BEFORE any deduction happens, so the same product on two lines
        // would pass the check twice against the same starting stock
        // (8 + 8 against a stock of 10) and oversell.
        $mergedItems = [];
        foreach ($validated['items'] as $itemData) {
            $productId = $itemData['product_id'];
            if (isset($mergedItems[$productId])) {
                $mergedItems[$productId]['quantity'] += $itemData['quantity'];
            } else {
                $mergedItems[$productId] = $itemData;
            }
        }
        $validated['items'] = array_values($mergedItems);

        $userId = \App\Helpers\ActivityLogger::currentUserId($request);
        $actingUser = auth('sanctum')->user()
            ?? ($userId ? \App\Models\User::find($userId) : null);

        if ($actingUser && $actingUser->role !== 'Admin') {
            foreach ($validated['items'] as $itemData) {
                $p = Product::find($itemData['product_id']);
                if ($p && !$p->belongsToStoreOf($actingUser)) {
                    if ($request->wantsJson() || $request->is('api/*')) {
                        return response()->json([
                            'success' => false,
                            'message' => "Access denied. Product '{$p->name}' does not belong to your store."
                        ], 403);
                    }
                    return redirect()->back()->withErrors([
                        'checkout' => "Access denied. Product '{$p->name}' does not belong to your store."
                    ]);
                }
            }
        }

        $member = null;
        if (!empty($validated['member_id'])) {
            $member = \App\Models\Member::where('id', $validated['member_id'])
                ->where('status', 'Active')
                ->first();

            // Tenant scoping: a cashier may only attach a member of their
            // own store — never spend another store member's credit/points.
            if ($member && $actingUser && !$member->belongsToStoreOf($actingUser)) {
                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json([
                        'success' => false,
                        'message' => "Access denied. Member '{$member->name}' does not belong to your store."
                    ], 403);
                }
                return redirect()->back()->withErrors([
                    'checkout' => "Access denied. Member '{$member->name}' does not belong to your store."
                ]);
            }
        }

        try {
            $sale = DB::transaction(function () use ($validated, $userId, $request, $member, $actingUser) {
                // 1. Calculate and verify stock
                $subtotal = 0;
                $lineItemsToCreate = [];
                $productsToUpdate = [];

                foreach ($validated['items'] as $itemData) {
                    // Lock product row for atomic update
                    $product = Product::where('id', $itemData['product_id'])->lockForUpdate()->firstOrFail();

                    if ($product->quantity < $itemData['quantity']) {
                        throw new \Exception("Insufficient stock for '{$product->name}'. Only {$product->quantity} {$product->unit} available.");
                    }

                    $itemSubtotal = $product->unit_price * $itemData['quantity'];
                    $subtotal += $itemSubtotal;

                    $lineItemsToCreate[] = [
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'quantity' => $itemData['quantity'],
                        'unit_price' => $product->unit_price,
                        'subtotal' => $itemSubtotal,
                    ];

                    $productsToUpdate[] = [
                        'product' => $product,
                        'quantity' => $itemData['quantity'],
                    ];
                }

                // 2. Compute Discounts
                $discountType = $validated['discount_type'] ?? 'none';
                $discountRate = (float) ($validated['discount_rate'] ?? 0);
                $discountAmount = 0;

                if ($discountType === 'senior_pwd') {
                    $discountRate = 20.00;
                    $discountAmount = $subtotal * 0.20;
                } elseif ($discountType === 'percentage' && $discountRate > 0) {
                    $discountAmount = $subtotal * ($discountRate / 100);
                } elseif ($discountType === 'fixed') {
                    $discountAmount = min($discountRate, $subtotal);
                }

                // Defense in depth: a discount can never exceed the subtotal.
                $discountAmount = min($discountAmount, $subtotal);

                $taxAmount = 0; // VAT included or calculated
                $totalAmount = max(0, $subtotal - $discountAmount + $taxAmount);

                // 2b. Apply member store credit (from prior point redemptions)
                $memberCreditUsed = 0;
                if ($member && $member->credit_balance > 0) {
                    $lockedMember = Member::where('id', $member->id)->lockForUpdate()->first();
                    $memberCreditUsed = min((float) $lockedMember->credit_balance, $totalAmount);
                    $totalAmount = max(0, $totalAmount - $memberCreditUsed);
                    $lockedMember->credit_balance = (float) $lockedMember->credit_balance - $memberCreditUsed;
                    $lockedMember->save();
                    $member = $lockedMember;
                }

                // Amount tendered is the cash/payment provided against the payable total amount
                $amountTendered = (float) $validated['amount_tendered'];

                // For electronic payments, tendered equals total if not explicitly higher
                if (in_array($validated['payment_method'], ['gcash', 'maya', 'card']) && $amountTendered < $totalAmount) {
                    $amountTendered = $totalAmount;
                }

                if ($amountTendered < $totalAmount) {
                    throw new \Exception("Amount tendered (₱" . number_format($amountTendered, 2) . ") is less than total amount (₱" . number_format($totalAmount, 2) . ").");
                }

                $changeAmount = max(0, $amountTendered - $totalAmount);

                // 3. Generate unique invoice number: POS-YYYYMMDD-XXXX
                // Lock the sales table for the date range so concurrent checkouts
                // serialize on the daily counter and never reuse an invoice number.
                $datePrefix = date('Ymd');
                $dailyCount = (int) DB::table('sales')
                    ->whereDate('created_at', today())
                    ->lockForUpdate()
                    ->count() + 1;
                $invoiceNo = 'POS-' . $datePrefix . '-' . str_pad($dailyCount, 4, '0', STR_PAD_LEFT);

                // 4. Create Sale Record
                $sale = Sale::create([
                    'invoice_no' => $invoiceNo,
                    'user_id' => $userId,
                    'customer_name' => $validated['customer_name'] ?? null,
                    'store_name' => $actingUser ? $actingUser->getStoreName() : 'SmartStock',
                    'customer_id_no' => $validated['customer_id_no'] ?? null,
                    'subtotal' => $subtotal,
                    'discount_type' => $discountType,
                    'discount_rate' => $discountRate,
                    'discount_amount' => $discountAmount,
                    'tax_amount' => $taxAmount,
                    'total_amount' => $totalAmount,
                    'payment_method' => $validated['payment_method'],
                    'payment_reference' => $validated['payment_reference'] ?? null,
                    'amount_tendered' => $amountTendered,
                    'change_amount' => $changeAmount,
                    'notes' => $validated['notes'] ?? null,
                    'credit_used' => $memberCreditUsed,
                    'member_id' => $member ? $member->id : null,
                    'status' => 'completed',
                ]);

                // 4b. Earn loyalty points for the member (1 pt per ₱1 spent)
                if ($member) {
                    $earned = \App\Models\Member::pointsForAmount((float) $sale->total_amount);
                    if ($earned > 0) {
                        $member->points_balance += $earned;
                        $member->total_points_earned += $earned;
                        $member->save();

                        \App\Models\MemberPointTransaction::create([
                            'member_id' => $member->id,
                            'type' => 'earn',
                            'points' => $earned,
                            'value' => 0,
                            'reference' => $invoiceNo,
                            'notes' => "Earned {$earned} points from sale {$invoiceNo}" . ($memberCreditUsed > 0 ? " (₱{$memberCreditUsed} credit applied)" : ''),
                            'user_id' => $userId,
                        ]);
                    }
                }

                // 5. Create SaleItems, Deduct Stock & Create Transaction Log
                foreach ($lineItemsToCreate as $item) {
                    $sale->items()->create($item);
                }

                foreach ($productsToUpdate as $item) {
                    /** @var Product $p */
                    $p = $item['product'];
                    $qtyDeducted = $item['quantity'];

                    $p->quantity -= $qtyDeducted;

                    // Recalculate status
                    if ($p->quantity == 0) {
                        $p->status = 'out';
                    } elseif ($p->quantity <= $p->min_stock) {
                        $p->status = 'low';
                    } elseif ($p->max_stock && $p->quantity <= ($p->max_stock * 0.5)) {
                        $p->status = 'medium';
                    } else {
                        $p->status = 'high';
                    }
                    $p->save();

                    // Record Transaction log
                    Transaction::create([
                        'product_id' => $p->id,
                        'user_id' => $userId,
                        'type' => 'stock_out',
                        'quantity' => $qtyDeducted,
                        'notes' => "[POS Sale Invoice #{$invoiceNo}]",
                    ]);
                }

                // 6. Audit Logging
                ActivityLogger::log(
                    'sale',
                    'Sale',
                    $sale->id,
                    "Processed POS Sale #{$invoiceNo} totaling ₱" . number_format($totalAmount, 2) . " via " . strtoupper($validated['payment_method']),
                    [
                        'invoice_no' => $invoiceNo,
                        'items_count' => count($lineItemsToCreate),
                        'total_amount' => $totalAmount,
                        'payment_method' => $validated['payment_method'],
                    ],
                    $userId
                );

                return $sale;
            });

            $sale->load(['items', 'user', 'member.user']);

            // Notify member mobile app if linked user account exists
            if ($sale->member && $sale->member->user) {
                try {
                    $earnedPoints = \App\Models\Member::pointsForAmount((float) $sale->total_amount);
                    $sale->member->user->notify(new MemberPurchaseNotification($sale, $earnedPoints));
                } catch (\Throwable $e) {
                    Log::warning("Could not send member purchase push notification: " . $e->getMessage());
                }
            }

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => true,
                    'message' => 'Sale completed successfully.',
                    'data' => $sale,
                ], 201);
            }

            return redirect()->back()->with([
                'success' => "Sale #{$sale->invoice_no} completed successfully!",
                'completedSale' => $sale,
            ]);

        } catch (\Throwable $e) {
            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return redirect()->back()->withErrors([
                'checkout' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Return thermal receipt data for printing.
     */
    public function receipt(Request $request, Sale $sale)
    {
        // Tenant scoping: Admins may view any receipt; Managers only their
        // own store's; Cashier/Staff only sales they personally rang up.
        $actorId = \App\Helpers\ActivityLogger::currentUserId($request);
        $actor = auth('sanctum')->user() ?? auth()->user() ?? ($actorId ? \App\Models\User::find($actorId) : null);

        $allowed = false;
        if ($actor) {
            if ($actor->role === 'Admin') {
                $allowed = true;
            } elseif ($actor->role === 'Manager') {
                $saleStoreOwnerId = $sale->user?->getStoreOwnerId();
                $allowed = $saleStoreOwnerId !== null && (int) $saleStoreOwnerId === (int) $actor->id;
            } else {
                $allowed = (int) $sale->user_id === (int) $actor->id;
            }
        }

        if (!$allowed) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.',
            ], 403);
        }

        $sale->load(['items.product', 'user']);

        return response()->json([
            'sale' => $sale,
        ]);
    }

    /**
     * Sales history for reprint or shift audit.
     */
    public function history(Request $request)
    {
        $userId = \App\Helpers\ActivityLogger::currentUserId($request);
        $userRole = session('user_role') ?? (auth()->user()?->role ?? 'Cashier');

        $query = Sale::with(['items', 'user'])->latest();

        // Cashier/Staff only see their own today shift sales; Managers see
        // their whole store's; Admins see everything.
        if (in_array($userRole, ['Cashier', 'Staff'])) {
            $query->where('user_id', $userId)->whereDate('created_at', today());
        } elseif ($userRole === 'Manager') {
            $cashierIds = \App\Models\User::where('created_by', $userId)->pluck('id')->toArray();
            $query->whereIn('user_id', array_merge([$userId], $cashierIds));
        }

        if ($request->search) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('invoice_no', 'like', "%{$s}%")
                  ->orWhere('customer_name', 'like', "%{$s}%");
            });
        }

        $sales = $query->paginate(20);

        return response()->json($sales);
    }

    /**
     * Void a completed sale and restore stock.
     */
    public function void(Request $request, Sale $sale)
    {
        $userRole = session('user_role') ?? (auth()->user()?->role ?? 'Cashier');

        if (!in_array($userRole, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Only Managers and Admins can void completed sales.',
            ], 403);
        }

        // Tenant scoping: a Manager may only void sales rung up in their
        // own store (the store of the cashier who made the sale). Admins
        // may void any store's sale.
        if ($userRole === 'Manager') {
            $actorId = \App\Helpers\ActivityLogger::currentUserId($request);
            $actor = auth('sanctum')->user() ?? ($actorId ? \App\Models\User::find($actorId) : null);
            $saleStoreOwnerId = $sale->user?->getStoreOwnerId();
            if (!$actor || $saleStoreOwnerId === null || (int) $saleStoreOwnerId !== (int) $actor->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Access denied. This sale belongs to another store.',
                ], 403);
            }
        }

        $alreadyVoided = false;

        DB::transaction(function () use ($sale, $request, &$alreadyVoided) {
            // Re-read and LOCK the sale inside the transaction. The
            // route-bound $sale is a stale snapshot: the already-voided
            // check used to run on it BEFORE the transaction opened, so
            // two concurrent voids (double-tap, client retry) both
            // passed and both restored stock and refunded credit.
            $lockedSale = Sale::where('id', $sale->id)->lockForUpdate()->first();
            if (!$lockedSale || $lockedSale->status === 'voided') {
                $alreadyVoided = true;
                return;
            }
            $sale = $lockedSale;

            $sale->load('items.product');

            foreach ($sale->items as $item) {
                if ($item->product) {
                    // Lock the product row for the restore, and recompute
                    // its status afterwards — this path previously saved
                    // the quantity without recomputing, so a product
                    // voided back from zero kept reading 'out'/'low'.
                    $product = Product::where('id', $item->product_id)->lockForUpdate()->first() ?? $item->product;
                    $product->quantity += $item->quantity;
                    $product->updateStatus();
                    $product->save();

                    Transaction::create([
                        'product_id' => $product->id,
                        'user_id' => \App\Helpers\ActivityLogger::currentUserId($request),
                        'type' => 'stock_in',
                        'quantity' => $item->quantity,
                        'notes' => "[VOID / Reversal of POS Sale #{$sale->invoice_no}]",
                    ]);
                }
            }

            // Reverse the member side of the sale: claw back the points it
            // earned and refund any store credit it consumed. Without this,
            // ring up a member sale -> void it -> repeat farms points, and
            // the member silently loses the credit they spent.
            if ($sale->member_id) {
                $member = \App\Models\Member::where('id', $sale->member_id)->lockForUpdate()->first();

                if ($member) {
                    $earned = (int) \App\Models\MemberPointTransaction::where('member_id', $member->id)
                        ->where('type', 'earn')
                        ->where('reference', $sale->invoice_no)
                        ->sum('points');

                    $creditRefund = (float) ($sale->credit_used ?? 0);

                    if ($earned > 0 || $creditRefund > 0) {
                        // Cap the clawback at the member's current balance:
                        // points already spent cannot be taken back, and the
                        // balance must never go negative.
                        $clawedBack = $earned > 0 ? min($earned, (int) $member->points_balance) : 0;

                        $member->points_balance -= $clawedBack;
                        $member->total_points_earned = max(0, (int) $member->total_points_earned - $earned);
                        $member->credit_balance = (float) $member->credit_balance + $creditRefund;
                        $member->save();

                        \App\Models\MemberPointTransaction::create([
                            'member_id' => $member->id,
                            'type' => 'void_reversal',
                            'points' => $clawedBack,
                            'value' => $creditRefund,
                            'reference' => $sale->invoice_no,
                            'notes' => "Void of sale {$sale->invoice_no}: reversed {$clawedBack} points"
                                . ($creditRefund > 0 ? ' and refunded ₱' . number_format($creditRefund, 2) . ' store credit' : '')
                                . ($earned > $clawedBack ? " ({$earned} points were earned; only {$clawedBack} remained in the balance)" : ''),
                            'user_id' => \App\Helpers\ActivityLogger::currentUserId($request),
                        ]);
                    }
                }
            }

            $sale->status = 'voided';
            $sale->save();

            ActivityLogger::log(
                'void',
                'Sale',
                $sale->id,
                "Voided POS Sale #{$sale->invoice_no} and restored inventory.",
                ['invoice_no' => $sale->invoice_no, 'total_amount' => $sale->total_amount],
                \App\Helpers\ActivityLogger::currentUserId($request)
            );
        });

        if ($alreadyVoided) {
            return response()->json([
                'success' => false,
                'message' => 'This sale is already voided.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Sale #{$sale->invoice_no} successfully voided and inventory restored.",
        ]);
    }
}
