<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Persist per-user Settings preferences.
     *
     * SettingsController::update() wrote the preference fields (low-stock
     * threshold, e-mail toggles, session timeout, 2FA flag) into the
     * session only — they evaporated at logout and never applied anywhere
     * else. They now live on the user row as a JSON column; the controller
     * merges saved values over the built-in defaults.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('preferences')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('preferences');
        });
    }
};
