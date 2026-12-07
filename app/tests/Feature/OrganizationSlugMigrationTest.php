<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrganizationSlugMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_organizations_get_unique_short_slugs_from_their_names(): void
    {
        $migration = $this->migration();
        $migration->down();

        $now = now();
        foreach (['Be-Webspace GmbH', 'BeWeb', '!!!', 'Default'] as $name) {
            DB::table('organizations')->insert(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }

        $migration->up();

        $this->assertSame(
            ['Be-Webspace GmbH' => 'beweb', 'BeWeb' => 'bewe2', '!!!' => 'org', 'Default' => 'defau'],
            Organization::query()->orderBy('id')->pluck('slug', 'name')->all(),
        );
        $this->assertMatchesRegularExpression(Organization::SLUG_PATTERN, Organization::query()->value('slug'));
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_11_20_090000_add_slug_to_organizations_and_scope_project_slugs.php');
    }
}
