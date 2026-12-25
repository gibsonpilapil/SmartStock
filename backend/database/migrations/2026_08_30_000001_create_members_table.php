<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SLP (Sustainable Livelihood Program) members — store customers who earn
     * loyalty points on purchase and can redeem them for store credit.
     */
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('slp_id')->nullable()->index();      // program ID
            $table->string('name');
            $table->string('contact_number')->nullable();
            $table->string('barcode')->nullable()->unique()->index(); // scannable at POS
            $table->integer('points_balance')->default(0);
            $table->decimal('credit_balance', 10, 2)->default(0); // ₱ store credit from redemptions
            $table->integer('total_points_earned')->default(0);
            $table->string('status')->default('Active'); // Active, Inactive
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
    }
};
