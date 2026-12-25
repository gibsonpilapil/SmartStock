<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable()->after('email');
            $table->enum('role', ['Admin', 'Manager', 'Cashier', 'Staff', 'Member'])->default('Cashier')->after('phone');
            $table->enum('status', ['Active', 'Inactive'])->default('Active')->after('role');
            $table->string('avatar')->nullable()->after('status');
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'role', 'status', 'avatar']);
        });
    }
};