<?php

namespace Tests\Feature;

use App\Enums\SecurityEventType;
use App\Models\SecurityEvent;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_login_is_logged_and_updates_last_login(): void
    {
        $user = User::factory()->create(['password' => 'a-long-enough-password']);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'a-long-enough-password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->last_login_at);
        $this->assertSame($user->id, SecurityEvent::where('type', SecurityEventType::LoginSucceeded)->sole()->user_id);
    }

    public function test_failed_login_is_logged_without_the_password(): void
    {
        $user = User::factory()->create();

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'wrong-password-attempt'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();

        $event = SecurityEvent::where('type', SecurityEventType::LoginFailed)->sole();

        $this->assertSame($user->email, $event->email);
        $this->assertStringNotContainsString('wrong-password-attempt', json_encode($event->toArray()));
    }

    public function test_inactive_users_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create(['password' => 'a-long-enough-password']);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'a-long-enough-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_deactivated_users_lose_access_to_the_panel(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)->get('/')->assertForbidden();
    }
}
