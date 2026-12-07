<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Organizations get a short key that prefixes every address
     * (org.project[.environment].name), so project slugs only need to be
     * unique within their organization.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('slug', 5)->nullable()->after('name');
        });

        $taken = [];

        foreach (DB::table('organizations')->orderBy('id')->get(['id', 'name']) as $organization) {
            $slug = $this->uniqueSlug((string) $organization->name, $taken);
            $taken[] = $slug;

            DB::table('organizations')->where('id', $organization->id)->update(['slug' => $slug]);
        }

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('slug', 5)->nullable(false)->change();
            $table->unique('slug');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->unique(['organization_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'slug']);
            $table->unique('slug');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }

    /**
     * Lowercase letters and digits of the name, at most five characters,
     * with a numeric suffix on collisions.
     *
     * @param  list<string>  $taken
     */
    private function uniqueSlug(string $name, array $taken): string
    {
        $base = substr(preg_replace('/[^a-z0-9]/', '', strtolower($name)), 0, 5) ?: 'org';
        $slug = $base;

        for ($i = 2; in_array($slug, $taken, true); $i++) {
            $slug = substr($base, 0, 5 - strlen((string) $i)).$i;
        }

        return $slug;
    }
};
