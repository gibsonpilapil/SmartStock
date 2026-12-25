<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Artisan;

class SettingsController extends Controller
{
    /**
     * Built-in preference defaults. Preferences persist on the user row
     * (users.preferences JSON, cast to array); before this they were
     * written to the session only and evaporated at logout.
     */
    private function defaultPreferences(): array
    {
        return [
            'low_stock_threshold' => 10,
            'email_low_stock' => true,
            'email_daily_report' => false,
            'email_transaction_alerts' => true,
            'theme' => 'light',
            'language' => 'en',
            'date_format' => 'MM/DD/YYYY',
            'session_timeout' => 30,
            'require_2fa' => false,
            'email_login_notifications' => true,
        ];
    }

    private function preferencesFor(User $user): array
    {
        return array_merge($this->defaultPreferences(), $user->preferences ?? []);
    }

    public function index()
    {
        $userId = session('user_id');
        $user = User::findOrFail($userId);

        // Profile fields + the user's persisted preferences (defaults when
        // nothing has been saved yet).
        $settings = array_merge([
            'display_name' => $user->name,
            'store_name' => $user->store_name ?? '',
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar' => $user->avatar,
        ], $this->preferencesFor($user));

        // Tenant scoping: Admins see every device and global stats;
        // Managers only their own store's devices and figures.
        $isManager = session('user_role') === 'Manager';
        $storeUserIds = $isManager
            ? array_merge([$userId], User::where('created_by', $userId)->pluck('id')->toArray())
            : null;

        $pushDevicesQuery = \App\Models\PushToken::with('user')
            ->orderBy('updated_at', 'desc');
        if ($isManager) {
            $pushDevicesQuery->whereIn('user_id', $storeUserIds);
        }
        $pushDevices = $pushDevicesQuery->get();

        $systemStats = [
            'total_products' => $isManager
                ? \App\Models\Product::where('user_id', $userId)->count()
                : \App\Models\Product::count(),
            'total_transactions' => $isManager
                ? \App\Models\Transaction::whereIn('user_id', $storeUserIds)->count()
                : \App\Models\Transaction::count(),
            'total_users' => $isManager
                ? count($storeUserIds)
                : \App\Models\User::count(),
            'active_devices' => $isManager
                ? \App\Models\PushToken::where('is_active', true)->whereIn('user_id', $storeUserIds)->count()
                : \App\Models\PushToken::where('is_active', true)->count(),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
        ];
        
        return inertia('Settings/Index', [
            'settings' => $settings,
            'pushDevices' => $pushDevices,
            'systemStats' => $systemStats,
        ]);
    }

    public function update(Request $request)
    {
        $userId = session('user_id');
        $user = User::findOrFail($userId);

        $validated = $request->validate([
            'display_name' => 'required|string|max:255',
            'store_name' => 'nullable|string|max:150',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'phone' => 'nullable|string',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:5120', // Max 5MB
            'current_password' => 'nullable|string',
            'password' => 'nullable|min:8|confirmed',
            'low_stock_threshold' => 'required|integer|min:1|max:1000',
            'email_low_stock' => 'boolean',
            'email_daily_report' => 'boolean',
            'email_transaction_alerts' => 'boolean',
            'session_timeout' => 'required|integer|min:5|max:120',
            'require_2fa' => 'boolean',
            'email_login_notifications' => 'boolean',
        ]);

        // Update user basic info
        $user->name = $validated['display_name'];
        $user->email = $validated['email'];

        if ($request->has('store_name')) {
            $user->store_name = $validated['store_name'] ?: null;
        }
        
        if (isset($validated['phone'])) {
            $user->phone = $validated['phone'];
        }

        // Handle avatar upload if provided
        if ($request->hasFile('avatar')) {
            // Delete old avatar if exists
            if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }
            
            // Store new avatar
            $avatarPath = $request->file('avatar')->store('avatars', 'public');
            $user->avatar = $avatarPath;
        }

        // Handle password change
        if ($request->filled('password')) {
            if (strtolower(trim($request->password)) === 'password') {
                return back()->withErrors(['password' => 'The new password cannot be the temporary default password.']);
            }

            \Illuminate\Support\Facades\DB::transaction(function () use ($user, $request) {
                $locked = User::where('id', $user->id)->lockForUpdate()->firstOrFail();

                // Prevent stale writes bypassing newer reset
                $sessionVersion = (int) session('password_reset_version', 0);
                if ((int) ($locked->password_reset_version ?? 0) !== $sessionVersion) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'current_password' => ['Your session has expired because your password was reset. Please log in again.'],
                    ]);
                }

                if (!$request->filled('current_password') || !Hash::check($request->current_password, $locked->password)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'current_password' => ['Current password is incorrect'],
                    ]);
                }

                if (Hash::check($request->password, $locked->password)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'password' => ['The new password must be different from your current password.'],
                    ]);
                }

                $locked->password = Hash::make($request->password);
                $locked->must_change_password = false;
                $locked->save();
            });

            // Rotate the session ID after a credential change, same as at login.
            session()->regenerate();
            session()->put('must_change_password', false);
            $user->refresh();
        }

        // Persist the preference fields on the user row — previously they
        // were stored in the session only and lost at logout.
        $user->preferences = array_merge($user->preferences ?? [], [
            'low_stock_threshold' => $validated['low_stock_threshold'],
            'email_low_stock' => $validated['email_low_stock'] ?? false,
            'email_daily_report' => $validated['email_daily_report'] ?? false,
            'email_transaction_alerts' => $validated['email_transaction_alerts'] ?? false,
            'session_timeout' => $validated['session_timeout'],
            'require_2fa' => $validated['require_2fa'] ?? false,
            'email_login_notifications' => $validated['email_login_notifications'] ?? false,
        ]);

        $user->save();

        // Keep the session copy in sync for anything reading it this request.
        session()->put('user_settings', array_merge(
            ['store_name' => $user->store_name ?? ''],
            $user->preferences ?? []
        ));
        session()->put('user_name', $user->name);
        session()->put('user_avatar', $user->avatar);

        return back()->with('success', 'Settings updated successfully');
    }

    public function uploadAvatar(Request $request)
    {
        $userId = session('user_id');
        $user = User::findOrFail($userId);

        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif|max:5120', // Max 5MB
        ]);

        // Delete old avatar if exists
        if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
            Storage::disk('public')->delete($user->avatar);
        }

        // Store new avatar
        $avatarPath = $request->file('avatar')->store('avatars', 'public');
        
        $user->update(['avatar' => $avatarPath]);
        session()->put('user_avatar', $avatarPath);

        return back()->with('success', 'Profile picture updated successfully');
    }

    public function removeAvatar()
    {
        $userId = session('user_id');
        $user = User::findOrFail($userId);

        // Delete avatar file if exists
        if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
            Storage::disk('public')->delete($user->avatar);
        }

        $user->update(['avatar' => null]);
        session()->forget('user_avatar');

        return back()->with('success', 'Profile picture removed successfully');
    }

    public function export()
    {
        $userId = session('user_id');
        $user = User::findOrFail($userId);
        $settings = $this->preferencesFor($user);
        
        $filename = 'settings_' . date('Y-m-d_H-i-s') . '.json';
        $content = json_encode($settings, JSON_PRETTY_PRINT);
        
        return response($content)
            ->header('Content-Type', 'application/json')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    public function exportData()
    {
        // Full DB dump is Admin-only (the route group comment says so, but
        // the check.admin middleware also admits Managers). Without this
        // gate a Manager could export every store's users/products/sales.
        $adminId = session('user_id');
        $admin = $adminId ? User::find($adminId) : null;
        if (!$admin || $admin->role !== 'Admin' || $admin->status !== 'Active') {
            return redirect()->route('settings.index')->withErrors(['error' => 'Access denied. Only Administrators can export all data.']);
        }

        // Export all application data
        $data = [
            'products' => \App\Models\Product::all(),
            'categories' => \App\Models\Category::all(),
            'transactions' => \App\Models\Transaction::all(),
            'users' => \App\Models\User::all(),
            'export_date' => now()->toDateTimeString(),
        ];
        
        $filename = 'inventory_export_' . date('Y-m-d_H-i-s') . '.json';
        $content = json_encode($data, JSON_PRETTY_PRINT);
        
        return response($content)
            ->header('Content-Type', 'application/json')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    public function clearCache()
    {
        // Same Admin-only gate as exportData (see above).
        $adminId = session('user_id');
        $admin = $adminId ? User::find($adminId) : null;
        if (!$admin || $admin->role !== 'Admin' || $admin->status !== 'Active') {
            return redirect()->route('settings.index')->withErrors(['error' => 'Access denied. Only Administrators can clear the cache.']);
        }

        Artisan::call('cache:clear');
        Artisan::call('config:clear');
        Artisan::call('route:clear');
        Artisan::call('view:clear');
        
        return back()->with('success', 'All caches have been cleared successfully.');
    }

    /**
     * Full system reset (Admin only): wipe all business data and every
     * non-Admin account, leaving a fresh install with only the Admin
     * login(s) — e.g. for client handover.
     *
     * Before deleting anything, snapshot copies of the main tables are
     * kept inside the database as `<table>_backup_<timestamp>` so the
     * reset can be undone by an INSERT ... SELECT back. The caller must
     * type RESET to confirm. Categories are intentionally kept: the boot
     * seeder re-creates the defaults on every start anyway.
     */
    public function fullReset(Request $request)
    {
        // Same Admin-only gate as exportData / clearCache.
        $adminId = session('user_id');
        $admin = $adminId ? User::find($adminId) : null;
        if (!$admin || $admin->role !== 'Admin' || $admin->status !== 'Active') {
            return redirect()->route('settings.index')->withErrors(['error' => 'Access denied. Only Administrators can perform a full system reset.']);
        }

        if (strtoupper(trim((string) $request->input('confirm', ''))) !== 'RESET') {
            return back()->withErrors(['error' => 'Full reset cancelled — type RESET to confirm.']);
        }

        // Run the steps in order and report exactly where a failure
        // stops, instead of surfacing a blind 500.
        $step = 'backup';
        $backups = [];
        $removed = [];
        $removedUsers = 0;
        try {
        // 1. Backups inside the database (the undo button). The points
        // ledger, activity log and push-device registry are backed up too —
        // previously they were wiped with no snapshot at all. The auth
        // token tables (personal_access_tokens, password_resets,
        // password_reset_tokens) are deliberately NOT backed up: restoring
        // them would resurrect the sessions and reset links this reset
        // exists to kill.
        $suffix = now()->format('Ymd_His');
        $backupTables = ['users', 'products', 'transactions', 'sales', 'sale_items', 'members', 'purchases', 'purchase_items', 'member_point_transactions', 'activity_logs', 'push_tokens'];
        foreach ($backupTables as $table) {
            $backupName = "{$table}_backup_{$suffix}";
            if (Schema::hasTable($table) && !Schema::hasTable($backupName)) {
                $this->backupTableForReset($table, $backupName);
                $backups[] = $backupName;
            }
        }

        // 2. Wipe all business data (children before parents; the token
        // and log tables may not exist in every install, so guard them).
        $step = 'wipe';
        $wipeTables = [
            'sale_items', 'sales', 'transactions',
            'purchase_items', 'purchases',
            'member_point_transactions', 'members',
            'products', 'activity_logs',
            'password_resets', 'password_reset_tokens',
            'personal_access_tokens', 'push_tokens',
        ];
        foreach ($wipeTables as $table) {
            if (Schema::hasTable($table)) {
                $removed[$table] = DB::table($table)->count();
                DB::table($table)->delete();
            }
        }

        // 3. Every account except the Admin(s). forceDelete: users are
        // soft-deletable now, but a full reset is a true wipe — leaving
        // soft-deleted rows behind would keep their e-mail addresses
        // reserved and block re-registration after handover.
        $step = 'user cleanup';
        $removedUsers = User::withTrashed()->where('role', '<>', 'Admin')->count();
        User::withTrashed()->where('role', '<>', 'Admin')->forceDelete();

        // Record the reset itself as the first entry of the fresh audit log.
        $step = 'audit log';
        \App\Helpers\ActivityLogger::log(
            'system_reset',
            'User',
            $admin->id,
            "Full system reset by {$admin->name} ({$admin->email}): removed "
                . ($removed['products'] ?? 0) . ' products, '
                . ($removed['sales'] ?? 0) . ' sales, '
                . ($removed['members'] ?? 0) . ' members, '
                . $removedUsers . ' user accounts. Backups: ' . implode(', ', $backups)
        );
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => "Full reset failed during the {$step} step: {$e->getMessage()} No later steps were run — check the database state before trying again."]);
        }

        // 4. Housekeeping: drop backup sets older than the newest 3 so the
        // *_backup_* tables do not accumulate forever (each reset adds 11).
        $pruned = $this->pruneResetBackups(3);

        return back()->with('success', 'Full system reset complete: removed '
            . ($removed['products'] ?? 0) . ' products, '
            . ($removed['transactions'] ?? 0) . ' stock logs, '
            . ($removed['sales'] ?? 0) . ' sales, '
            . ($removed['members'] ?? 0) . ' members and '
            . $removedUsers . ' user accounts. Only Admin account(s) remain. '
            . 'Backup tables created: ' . implode(', ', $backups) . '.'
            . ($pruned > 0 ? " Pruned {$pruned} old backup table(s); the newest 3 backup sets were kept." : ''));
    }

    /**
     * Snapshot one table into its backup table.
     *
     * The production database is TiDB, which does NOT support
     * CREATE TABLE ... AS SELECT (MySQL-compatibility gap #4754), so
     * the backup is built as CREATE TABLE ... LIKE + INSERT INTO ...
     * SELECT, which works on both TiDB and MySQL. SQLite (used by the
     * test suite) has no CREATE TABLE ... LIKE, so fall back to
     * CREATE TABLE ... AS SELECT there.
     */
    private function backupTableForReset(string $table, string $backupName): void
    {
        try {
            DB::statement("CREATE TABLE `{$backupName}` LIKE `{$table}`");
            DB::statement("INSERT INTO `{$backupName}` SELECT * FROM `{$table}`");
        } catch (\Throwable $e) {
            Schema::dropIfExists($backupName);
            DB::statement("CREATE TABLE `{$backupName}` AS SELECT * FROM `{$table}`");
        }
    }

    /**
     * Drop reset backup tables older than the newest $keepSets sets.
     * A "set" is every `<table>_backup_<Ymd_His>` sharing one timestamp
     * suffix. Housekeeping only: any failure is swallowed so pruning can
     * never fail a reset that already succeeded. Returns the number of
     * tables dropped.
     */
    private function pruneResetBackups(int $keepSets): int
    {
        try {
            $driver = DB::connection()->getDriverName();
            $names = $driver === 'sqlite'
                ? collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'table'"))->pluck('name')
                : collect(DB::select('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()'))->pluck('name');

            $sets = [];
            foreach ($names as $name) {
                if (preg_match('/_backup_(\d{8}_\d{6})$/', (string) $name, $m)) {
                    $sets[$m[1]][] = $name;
                }
            }

            krsort($sets); // Ymd_His suffixes sort chronologically as strings

            $dropped = 0;
            foreach (array_slice($sets, $keepSets, null, true) as $tables) {
                foreach ($tables as $table) {
                    Schema::dropIfExists($table);
                    $dropped++;
                }
            }

            return $dropped;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function reset()
    {
        $userId = session('user_id');
        $user = User::findOrFail($userId);

        // Reset the persisted preferences to defaults (previously this only
        // rewrote the session copy, so the "reset" never actually stuck).
        $user->preferences = $this->defaultPreferences();
        $user->save();

        session()->put('user_settings', $this->defaultPreferences());
        return back()->with('success', 'Settings have been reset to default values.');
    }
        
    public function sendTestNotification(Request $request)
    {
        $userId = session('user_id');
        $user = User::with('pushTokens')->findOrFail($userId);

        $activeTokens = $user->pushTokens->where('is_active', true);
        if ($activeTokens->isEmpty()) {
            return back()->with('error', 'No active mobile push tokens registered for your account. Log in on the Expo mobile app first.');
        }

        try {
            $user->notify(new \App\Notifications\StockAlertNotification('Diagnostic test notification from SmartStock Admin Console. Push alert is working properly!'));
            \App\Helpers\ActivityLogger::log('diagnostic', 'PushToken', 0, "Triggered test push notification to {$activeTokens->count()} device(s)");
            return back()->with('success', "Test push notification sent successfully to {$activeTokens->count()} active device(s).");
        } catch (\Exception $e) {
            return back()->with('error', 'Failed to dispatch push notification: ' . $e->getMessage());
        }
    }
}