<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Member barcodes: unique per store, not global.
     *
     * members.barcode carried a global unique index — the same trap
     * product barcodes had before PR #3. Two different stores whose SLP
     * members happen to share a card/barcode number could not both
     * register their member. The tenant key for members is created_by
     * (the store's Manager), so uniqueness now applies within it.
     * Existing data cannot violate the composite index (the global one
     * was stricter), and NULL barcodes remain exempt as before.
     * Validation in MemberController is scoped to match.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique(['barcode']);
            $table->unique(['created_by', 'barcode']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique(['created_by', 'barcode']);
            $table->unique('barcode');
        });
    }
};
