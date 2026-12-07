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
        Schema::create('object_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('config_object_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            // Master-key ciphertext for sensitive types, plain text otherwise; binaries are base64 encoded first.
            $table->longText('content');
            $table->boolean('is_encrypted');
            $table->unsignedInteger('size')->comment('Plaintext size in bytes');
            $table->string('filename')->nullable();
            $table->unsignedInteger('restored_from_version')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['config_object_id', 'version']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('object_versions');
    }
};
