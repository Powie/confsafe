<?php

namespace Tests\Feature;

use App\Filament\Pages\Tools;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ToolsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_tools_page_shows_environment_examples_with_the_server_url(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(Tools::getUrl())
            ->assertOk()
            ->assertSee('export CONFSAFE_URL="'.url('/').'"')
            ->assertSee('export CONFSAFE_TOKEN="'.config('confsafe.tokens.project_prefix').'YOUR_TOKEN"')
            ->assertSee('$env:CONFSAFE_URL = "'.url('/').'"')
            ->assertSee('$env:CONFSAFE_TOKEN');
    }

    public function test_tools_page_requires_login(): void
    {
        $this->get(Tools::getUrl())->assertRedirect();
    }
}
