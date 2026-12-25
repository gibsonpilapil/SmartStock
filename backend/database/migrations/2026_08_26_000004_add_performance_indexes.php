<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['type', 'created_at'], 'transactions_type_created_at_idx');
            $table->index(['product_id', 'type'], 'transactions_product_id_type_idx');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index('status', 'products_status_idx');
            $table->index('expiry_date', 'products_expiry_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_type_created_at_idx');
            $table->dropIndex('transactions_product_id_type_idx');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_status_idx');
            $table->dropIndex('products_expiry_date_idx');
        });
    }
};
