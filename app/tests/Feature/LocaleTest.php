<?php

namespace Tests\Feature;

use App\Filament\Auth\Pages\EditProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_german_is_the_default_language(): void
    {
        // Symfony test requests send "Accept-Language: en-us" unless overridden.
        $this->withHeader('Accept-Language', '')
            ->get('/login')
            ->assertOk()
            ->assertSee('lang="de"', escape: false)
            ->assertSee('Mit Passkey anmelden');
    }

    public function test_browser_language_is_used_on_the_login_page(): void
    {
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->get('/login')
            ->assertSee('lang="en"', escape: false)
            ->assertSee('Authenticate using passkey');
    }

    public function test_unsupported_browser_language_falls_back_to_german(): void
    {
        $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9')
            ->get('/login')
            ->assertSee('lang="de"', escape: false);
    }

    public function test_saved_user_language_wins_over_the_browser(): void
    {
        $user = User::factory()->superAdmin()->create(['locale' => 'en']);

        $this->actingAs($user)
            ->withHeader('Accept-Language', 'de-DE')
            ->get('/users')
            ->assertSee('lang="en"', escape: false)
            ->assertSee('Last login');
    }

    public function test_user_can_choose_a_language_in_the_profile(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['locale' => 'en'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(EditProfile::getUrl());

        $this->assertSame('en', $user->refresh()->locale);
    }

    public function test_profile_rejects_unsupported_languages(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(EditProfile::class)
            ->fillForm(['locale' => 'fr'])
            ->call('save')
            ->assertHasFormErrors(['locale']);
    }

    public function test_notifications_use_the_user_language(): void
    {
        $this->assertSame('en', User::factory()->make(['locale' => 'en'])->preferredLocale());
        $this->assertSame('de', User::factory()->make(['locale' => null])->preferredLocale());
    }
}
