<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\MemberPointTransaction;
use App\Models\User;
use App\Helpers\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    /**
     * Gate: only Admin and Manager manage SLP members.
     */
    private function ensureManager(): ?\Illuminate\Http\RedirectResponse
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Only Administrators and Managers can manage members.']);
        }
        return null;
    }

    /**
     * Gate: Manager can only view and manage members they created.
     */
    private function ensureOwnership(Member $member): ?\Illuminate\Http\RedirectResponse
    {
        if (session('user_role') === 'Manager' && (!$member->created_by || $member->created_by != session('user_id'))) {
            return redirect()->route('members.index')->withErrors(['error' => 'Access denied. You can only manage members you created.']);
        }
        return null;
    }

    public function index(Request $request)
    {
        if ($redirect = $this->ensureManager()) {
            return $redirect;
        }

        $search = $request->get('search');
        $query = Member::query()
            ->withCount('pointTransactions')
            ->where(function ($q) {
                $q->whereNull('user_id')
                  ->orWhereHas('user', function ($u) {
                      $u->where('role', 'Member');
                  });
            });

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('slp_id', 'like', "%{$search}%")
                  ->orWhere('contact_number', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        $members = $query->orderBy('name');

        // Manager tenant scoping: Manager only sees members they created
        if (session('user_role') === 'Manager') {
            $query->where('created_by', session('user_id'));
        }

        $members = $query->paginate(20)->withQueryString();

        return inertia('Members/Index', compact('members', 'search'));
    }

    public function create()
    {
        if ($redirect = $this->ensureManager()) {
            return $redirect;
        }
        return inertia('Members/Create');
    }

    public function store(Request $request)
    {
        if ($redirect = $this->ensureManager()) {
            return $redirect;
        }

        $isAdmin = session('user_role') === 'Admin';
        $allowedRoles = $isAdmin ? 'Member,Cashier,Staff,Manager' : 'Member,Cashier,Staff';

        $validated = $request->validate([
            'slp_id' => 'nullable|string|max:50',
            'name' => 'required|string|max:150',
            'contact_number' => 'nullable|string|max:50',
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('members', 'barcode')->where('created_by', session('user_id'))],
            'role' => "nullable|string|in:{$allowedRoles}",
            'status' => 'nullable|string|in:Active,Inactive',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'store_name' => 'nullable|string|max:150',
        ]);

        $status = $validated['status'] ?? 'Active';
        $role = $validated['role'] ?? 'Member';
        $creatorId = session('user_id');

        // 1. Create linked login User with selected role
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['contact_number'] ?? null,
            'role' => $role,
            'status' => $status,
            'created_by' => $creatorId,
            'store_name' => $role === 'Manager' ? ($validated['store_name'] ?? null) : null,
        ]);

        // 2. Create SLP Member profile linked to User ONLY if role is Member (customer)
        if ($role === 'Member') {
            Member::create([
                'user_id' => $user->id,
                'created_by' => $creatorId,
                'slp_id' => $validated['slp_id'] ?? null,
                'name' => $validated['name'],
                'contact_number' => $validated['contact_number'] ?? null,
                'barcode' => $validated['barcode'] ?? null,
                'status' => $status,
                'points_balance' => 0,
                'credit_balance' => 0,
                'total_points_earned' => 0,
            ]);
        }

        ActivityLogger::log('create', 'User', $user->id, "Created account '{$user->name}' ({$role})", [
            'user_id' => $user->id,
            'role' => $role,
        ]);

        return redirect()->route('members.index')->with('success', "Account '{$user->name}' ({$role}) created successfully.");
    }

    public function show(Member $member)
    {
        if ($redirect = $this->ensureManager()) {
            return $redirect;
        }
        if ($redirect = $this->ensureOwnership($member)) {
            return $redirect;
        }

        $member->load(['pointTransactions' => function ($q) {
            $q->orderBy('created_at', 'desc')->with('user');
        }]);

        $rates = [
            'earn_per_peso' => (float) config('loyalty.earn_per_peso', 1),
            'redeem_points' => (int) config('loyalty.redeem_points', 100),
            'redeem_peso' => (float) config('loyalty.redeem_peso', 5),
        ];

        return inertia('Members/Show', compact('member', 'rates'));
    }

    public function edit(Member $member)
    {
        if ($redirect = $this->ensureManager()) {
            return $redirect;
        }
        if ($redirect = $this->ensureOwnership($member)) {
            return $redirect;
        }
        return inertia('Members/Edit', compact('member'));
    }

    public function update(Request $request, Member $member)
    {
        if ($redirect = $this->ensureManager()) {
            return $redirect;
        }
        if ($redirect = $this->ensureOwnership($member)) {
            return $redirect;
        }

        $validated = $request->validate([
            'slp_id' => 'nullable|string|max:50',
            'name' => 'required|string|max:150',
            'contact_number' => 'nullable|string|max:50',
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('members', 'barcode')->where('created_by', $member->created_by)->ignore($member->id)],
            'status' => 'nullable|string|in:Active,Inactive',
        ]);

        $member->update($validated);

        return redirect()->route('members.show', $member)->with('success', 'Member updated successfully.');
    }

    public function destroy(Member $member)
    {
        if ($redirect = $this->ensureManager()) {
            return $redirect;
        }
        if ($redirect = $this->ensureOwnership($member)) {
            return $redirect;
        }

        DB::transaction(function () use ($member) {
            $member->delete();

            // Deactivate the member's login account with them: previously
            // the linked User stayed Active and could still sign in to
            // the app with no member profile behind it. Revoking the
            // Sanctum tokens also ends any live mobile session.
            if ($member->user_id) {
                $user = User::find($member->user_id);
                if ($user && $user->role === 'Member') {
                    $user->status = 'Inactive';
                    $user->save();
                    $user->tokens()->delete();
                }
            }
        });

        return redirect()->route('members.index')->with('success', 'Member removed successfully.');
    }

    /**
     * Redeem points into ₱ store credit (applied to member's next purchase).
     */
    public function redeem(Request $request, Member $member)
    {
        if ($redirect = $this->ensureManager()) {
            return $redirect;
        }
        if ($redirect = $this->ensureOwnership($member)) {
            return $redirect;
        }

        $validated = $request->validate([
            'points' => 'required|integer|min:1',
        ]);

        $points = $validated['points'];

        if ($points > $member->points_balance) {
            return back()->withErrors(['error' => 'Requested points exceed the member\'s balance.']);
        }

        $credit = Member::creditForPoints($points);

        DB::transaction(function () use ($member, $points, $credit, $request) {
            // Lock the member row so concurrent redemptions cannot
            // double-spend the same points balance.
            $locked = Member::where('id', $member->id)->lockForUpdate()->first();
            if ($locked->points_balance < $points) {
                throw new \Exception('Requested points exceed the member\'s balance.');
            }
            $locked->points_balance -= $points;
            $locked->credit_balance = (float) $locked->credit_balance + $credit;
            $locked->save();

            MemberPointTransaction::create([
                'member_id' => $locked->id,
                'type' => 'redeem',
                'points' => $points,
                'value' => $credit,
                'reference' => 'REDEEM',
                'notes' => "Redeemed {$points} points for ₱{$credit} store credit.",
                'user_id' => \App\Helpers\ActivityLogger::currentUserId($request),
            ]);
        });

        return redirect()->route('members.show', $member)
            ->with('success', "Redeemed {$points} points → ₱{$credit} store credit added.");
    }

    /**
     * API list of active members for POS selection.
     */
    public function apiList(Request $request)
    {
        $search = trim((string) $request->get('search', ''));
        // Tenant scoping: only members of the caller's store are listed.
        // Admin sees all; Manager/Cashier/Staff see their store owner's
        // members; Member sees only their own profile.
        $query = Member::query()
            ->forUser($request->user())
            ->where('status', 'Active')
            ->where(function ($q) {
                $q->whereNull('user_id')
                  ->orWhereHas('user', function ($u) {
                      $u->where('role', 'Member');
                  });
            });

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('slp_id', 'like', "%{$search}%")
                  ->orWhere('contact_number', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        $members = $query->orderBy('name')->limit(50)->get([
            'id', 'user_id', 'name', 'slp_id', 'contact_number', 'barcode', 'points_balance', 'credit_balance'
        ]);

        return response()->json([
            'success' => true,
            'data' => $members,
        ]);
    }

    /**
     * API/lookup helper used by POS to resolve a member by barcode or SLP id.
     * Returns minimal public member info (no auth required beyond app login).
     */
    public function lookup(Request $request)
    {
        $code = trim((string) $request->get('code', ''));
        if (!$code) {
            return response()->json(['success' => false, 'message' => 'Code required'], 422);
        }

        // Tenant scoping: a member from another store resolves as
        // "not found", exactly like the product barcode lookup.
        $member = Member::forUser($request->user())
            ->where(function ($q) use ($code) {
                $q->where('barcode', $code)
                  ->orWhere('slp_id', $code);
            })
            ->where('status', 'Active')
            ->where(function ($q) {
                $q->whereNull('user_id')
                  ->orWhereHas('user', function ($u) {
                      $u->where('role', 'Member');
                  });
            })
            ->first();

        if (!$member) {
            return response()->json(['success' => false, 'message' => 'Member not found'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $member->id,
                'name' => $member->name,
                'slp_id' => $member->slp_id,
                'points_balance' => $member->points_balance,
                'credit_balance' => $member->credit_balance,
            ],
        ]);
    }

    /**
     * Mobile (Sanctum) endpoint: the logged-in member views their own
     * SLP profile, store credit, loyalty points, and purchase history.
     * Members are linked to a User record via members.user_id.
     */
    public function me(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'Member') {
            return response()->json([
                'success' => false,
                'message' => 'Only members can access this resource.',
            ], 403);
        }

        $member = $user->member;

        if (!$member) {
            return response()->json([
                'success' => false,
                'message' => 'No SLP member profile is linked to this account.',
            ], 404);
        }

        $history = \App\Models\Sale::with(['items', 'user'])
            ->where('member_id', $member->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => [
                'member' => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'slp_id' => $member->slp_id,
                    'contact_number' => $member->contact_number,
                    'points_balance' => $member->points_balance,
                    'credit_balance' => $member->credit_balance,
                    'total_points_earned' => $member->total_points_earned,
                    'status' => $member->status,
                ],
                'history' => $history,
            ],
        ]);
    }
}
