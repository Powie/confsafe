<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('config_objects', function (Blueprint $table) {
            // Remembers which expiry notice was sent for which valid_until, so each notice goes out once.
            $table->timestamp('expiry_notified_until')->nullable()->after('valid_until');
            $table->unsignedSmallInteger('expiry_notified_days')->nullable()->after('expiry_notified_until');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('config_objects', function (Blueprint $table) {
            $table->dropColumn(['expiry_notified_until', 'expiry_notified_days']);
        });
    }
};
