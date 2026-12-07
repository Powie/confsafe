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
        Schema::create('config_objects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            // Null means the object belongs to the project and applies to all environments.
            $table->foreignId('environment_id')->nullable()->constrained()->restrictOnDelete();
            // Unique indexes treat NULLs as distinct, so project-level objects need a non-null key.
            $table->unsignedBigInteger('environment_key')->storedAs('coalesce(environment_id, 0)');
            $table->string('name', 64);
            $table->string('type', 32)->index();
            $table->text('description')->nullable();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->unsignedInteger('current_version')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'environment_key', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('config_objects');
    }
};
