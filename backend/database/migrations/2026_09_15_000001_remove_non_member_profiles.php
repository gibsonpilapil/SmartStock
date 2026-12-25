<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Remove errant Member records linked to staff/admin/cashier users.
     * Only true SLP customers (role = 'Member') or unlinked members should exist in members table.
     */
    public function up(): void
    {
        $staffUserIds = DB::table('users')
            ->whereIn('role', ['Cashier', 'Staff', 'Manager', 'Admin'])
            ->pluck('id');

        if ($staffUserIds->isNotEmpty()) {
            DB::table('members')
                ->whereIn('user_id', $staffUserIds)
                ->delete();
        }
    }

    public function down(): void
    {
        // One-way data cleanup of invalid records
    }
};
