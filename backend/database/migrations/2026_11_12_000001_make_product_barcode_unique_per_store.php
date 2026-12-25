<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Barcode uniqueness was global: a barcode used by one store blocked
     * every other store from carrying the same product, and re-adding an
     * existing product in your own store failed validation instead of
     * restocking it.
     *
     * Make it per store instead: unique on (user_id, barcode), where
     * user_id is the store owner (Manager). Existing data cannot violate
     * the new index — the old global unique already guaranteed no two
     * products share a barcode at all.
     *
     * There is deliberately no unique index on product name: stores may
     * already hold duplicate-name rows created before the duplicate-merge
     * fix, and adding one would make this migration fail on that data.
     * Name duplicates are handled in the application layer instead
     * (ProductController::store merges into the existing product).
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['barcode']);
            $table->unique(['user_id', 'barcode']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'barcode']);
            $table->unique('barcode');
        });
    }
};
