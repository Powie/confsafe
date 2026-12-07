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
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('name', 16);
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // Null means the token may read all environments of the project.
            $table->foreignId('environment_id')->nullable()->constrained()->cascadeOnDelete();
            // Set for user tokens, null for project tokens.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // SHA-256 of the full token; the plaintext is only shown once.
            $table->char('token_hash', 64)->unique();
            $table->string('hint', 16)->comment('Prefix and last characters for recognition');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
