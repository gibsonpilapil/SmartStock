<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Record how much member store credit each sale consumed.
     *
     * Checkout applied member credit but never persisted the amount, so a
     * later void had no way to refund it. New sales store it in
     * credit_used; pre-existing sales keep the default 0 (their credit
     * spend was never recorded and cannot be reconstructed).
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('credit_used', 10, 2)->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('credit_used');
        });
    }
};
