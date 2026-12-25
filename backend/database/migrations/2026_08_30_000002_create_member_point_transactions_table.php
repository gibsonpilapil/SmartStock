<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit trail for member point earn/redeem events.
     */
    public function up(): void
    {
        Schema::create('member_point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->onDelete('cascade');
            $table->string('type');     // earn, redeem
            $table->integer('points');  // positive amount of points moved
            $table->decimal('value', 10, 2)->default(0); // ₱ value (for redeem)
            $table->string('reference')->nullable(); // invoice_no / redemption note
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();

            $table->index('member_id');
            $table->index('type');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_point_transactions');
    }
};
