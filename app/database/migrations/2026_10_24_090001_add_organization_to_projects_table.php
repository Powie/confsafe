<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Existing projects move into a "Default" organization owned by all global
     * admins, so nobody loses access when admin rights become per organization.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        if (DB::table('projects')->exists()) {
            $now = now();
            $organizationId = DB::table('organizations')->insertGetId([
                'name' => 'Default',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('projects')->update(['organization_id' => $organizationId]);

            DB::table('organization_user')->insert(
                DB::table('users')
                    ->where('role', UserRole::GlobalAdmin->value)
                    ->pluck('id')
                    ->map(fn (int $userId): array => [
                        'organization_id' => $organizationId,
                        'user_id' => $userId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                    ->all(),
            );
        }

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });
    }
};
