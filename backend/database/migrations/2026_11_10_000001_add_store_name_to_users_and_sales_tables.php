<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('store_name', 150)->nullable()->after('name');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->string('store_name', 150)->nullable()->after('customer_name');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('store_name');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('store_name');
        });
    }
};
