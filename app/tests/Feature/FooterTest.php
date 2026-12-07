<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Pages\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FooterTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_semantic_version_and_copyright(): void
    {
        config(['confsafe.version' => '1.2.3']);

        $this->actingAs(User::factory()->create())
            ->get(Dashboard::getUrl())
            ->assertOk()
            ->assertSee('CONFSAFE v1.2.3')
            ->assertSee('&copy; powie.de', escape: false)
            ->assertSee('https://confsafe.powie.de');
    }

    public function test_login_page_shows_build_version_without_prefix(): void
    {
        config(['confsafe.version' => '0fb53e4']);

        $this->get(route('filament.admin.auth.login'))
            ->assertOk()
            ->assertSee('CONFSAFE 0fb53e4')
            ->assertSee('confsafe.powie.de');
    }

    public function test_footer_links_to_the_configured_source_code(): void
    {
        config(['confsafe.source_url' => 'https://git.example.com/fork/confsafe']);

        $this->get(route('filament.admin.auth.login'))
            ->assertOk()
            ->assertSee('href="https://git.example.com/fork/confsafe"', escape: false)
            ->assertSee('Source code')
            ->assertDontSee('>GitHub<', escape: false)
            ->assertSee('AGPL-3.0');
    }

    public function test_footer_names_github_when_the_source_is_hosted_there(): void
    {
        config(['confsafe.source_url' => 'https://github.com/powie/confsafe']);

        $this->get(route('filament.admin.auth.login'))
            ->assertOk()
            ->assertSee('href="https://github.com/powie/confsafe"', escape: false)
            ->assertSee('>GitHub<', escape: false);
    }
}
