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
        Schema::create('secret_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('config_object_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            // SHA-256 of the link token; the token itself is only shown once.
            $table->char('token_hash', 64)->unique();
            // Master-key encrypted snapshot; cleared when viewed, revoked or expired.
            $table->longText('content')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->string('consumed_ip', 45)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('secret_shares');
    }
};
