<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Expand the users.role enum to include the two mobile-only roles
     * requested by the client: 'Staff' (inventory + barcode price-check only)
     * and 'Member' (SLP participants who log in to view their own credits/history).
     * Admin stays allowed on mobile per project decision.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('Admin','Manager','Cashier','Staff','Member') NOT NULL DEFAULT 'Cashier'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('Admin','Manager','Cashier') NOT NULL DEFAULT 'Cashier'");
        }
    }
};
