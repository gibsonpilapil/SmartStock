<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\ActivityLog;
use App\Helpers\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index()
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Admin/Manager only.']);
        }

        $query = User::orderBy('created_at', 'desc');

        // Manager tenant scoping: Manager only sees accounts they created + their own account
        if (session('user_role') === 'Manager') {
            $currentUserId = session('user_id');
            $query->where(function ($q) use ($currentUserId) {
                $q->where('created_by', $currentUserId)
                  ->orWhere('id', $currentUserId);
            });
        }

        $users = $query->get();

        // Audit Trail: Admin sees all; Manager sees their own actions & actions on their created users
        $logQuery = ActivityLog::with('user')->orderBy('created_at', 'desc');
        if (session('user_role') === 'Manager') {
            $currentUserId = session('user_id');
            $createdUserIds = User::where('created_by', $currentUserId)->pluck('id')->toArray();
            $managedIds = array_merge([$currentUserId], $createdUserIds);

            $logQuery->where(function ($q) use ($currentUserId, $managedIds) {
                $q->where('user_id', $currentUserId)
                  ->orWhere(function ($sub) use ($managedIds) {
                      $sub->where('model', 'User')
                          ->whereIn('model_id', $managedIds);
                  });
            });
        }
        $activityLogs = $logQuery->take(100)->get();

        return inertia('Users/Index', compact('users', 'activityLogs'));
    }

    public function create()
    {
        return redirect()->route('members.create');
    }

    public function store(Request $request)
    {
        return redirect()->route('members.create');
    }

    public function show(User $user)
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Admin/Manager only.']);
        }

        // Manager tenant scoping: can only view users they created or self
        if (session('user_role') === 'Manager') {
            $currentUserId = session('user_id');
            if ($user->id != $currentUserId && $user->created_by != $currentUserId) {
                return redirect()->route('users.index')->withErrors(['error' => 'Access denied. You can only view users you created.']);
            }
        }

        $user->load('member');
        // There is no Users/Show page — viewing a user used to crash on
        // the missing component. The edit page is the functional view.
        return redirect()->route('users.edit', $user);
    }

    public function edit(User $user)
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Admin/Manager only.']);
        }

        // Admins can edit anyone; Managers can edit non-admin roles they created (or themselves)
        if (session('user_role') !== 'Admin') {
            if ($user->role === 'Admin') {
                return redirect()->route('users.index')->withErrors(['error' => 'Access denied. You cannot edit Admin accounts.']);
            }
            $currentUserId = session('user_id');
            if ($user->id != $currentUserId && $user->created_by != $currentUserId) {
                return redirect()->route('users.index')->withErrors(['error' => 'Access denied. You can only edit users you created.']);
            }
        }

        return inertia('Users/Edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Admin/Manager only.']);
        }

        $currentUserRole = session('user_role');
        $currentUserId = session('user_id');

        // Managers cannot modify Admin accounts or users they did not create
        if ($currentUserRole !== 'Admin') {
            if ($user->role === 'Admin' || in_array($request->role, ['Admin']) || $request->role === 'admin') {
                return redirect()->route('users.index')->withErrors(['error' => 'Access denied. Only Admins can modify Admin accounts.']);
            }
            if ($user->id != $currentUserId && $user->created_by != $currentUserId) {
                return redirect()->route('users.index')->withErrors(['error' => 'Access denied. You can only modify users you created.']);
            }
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'phone' => 'nullable|string',
            'role' => ['required', 'in:Admin,Manager,Cashier,Staff,Member'],
            'status' => 'required|in:Active,Inactive',
        ]);

        // Block role escalation to Admin for non-admins
        if ($currentUserRole !== 'Admin' && $validated['role'] === 'Admin') {
            $validated['role'] = $user->role;
        }

        $user->update($validated);

        ActivityLogger::log('update', 'User', $user->id, "Updated user account '{$user->name}' ({$user->role}, {$user->status})");

        return redirect()->route('users.index')->with('success', 'User updated successfully.');
    }

    public function destroy(User $user)
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Admin/Manager only.']);
        }

        // Prevent self-delete
        if ($user->id == session('user_id')) {
            return back()->withErrors(['error' => 'You cannot delete your own account.']);
        }

        // Admins can delete anyone; Managers can only delete accounts they created
        if (session('user_role') !== 'Admin') {
            if ($user->role === 'Admin') {
                return redirect()->route('users.index')->withErrors(['error' => 'Access denied. Only Admins can delete Admin accounts.']);
            }
            if ($user->created_by != session('user_id')) {
                return redirect()->route('users.index')->withErrors(['error' => 'Access denied. You can only delete users you created.']);
            }
        }

        ActivityLogger::log('delete', 'User', $user->id, "Deleted user account '{$user->name}'");
        $user->delete();

        return redirect()->route('users.index')->with('success', 'User deleted successfully.');
    }
}
