<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Soft deletes for users and members.
     *
     * Deleting a user hard-deleted the row, and the FK cascades then wiped
     * their sales, stock ledger, purchases and activity logs with it —
     * the store's history vanished with the account. Deleting a member
     * likewise erased their whole points history. Both are now soft:
     * the row (and everything pointing at it) stays, the account simply
     * disappears from lookups and can no longer sign in. The full system
     * reset still hard-wipes via forceDelete.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('members', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('members', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
