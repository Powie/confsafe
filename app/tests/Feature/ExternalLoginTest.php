<?php

namespace Tests\Feature;

use App\Enums\SecurityEventType;
use App\Models\SecurityEvent;
use App\Models\User;
use DutchCodingCompany\FilamentSocialite\Http\Middleware\PanelFromUrlQuery;
use DutchCodingCompany\FilamentSocialite\Models\SocialiteUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as OauthUser;
use Mockery;
use Tests\TestCase;

class ExternalLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_passkey_login_is_only_allowed_for_active_users(): void
    {
        $active = (new Passkey)->setRelation('user', User::factory()->create());
        $inactive = (new Passkey)->setRelation('user', User::factory()->inactive()->create());

        $this->assertTrue(Passkeys::allowsLogin(request(), $active));
        $this->assertFalse(Passkeys::allowsLogin(request(), $inactive));
    }

    public function test_login_page_offers_passkeys_and_configured_oauth_providers(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('passkey', escape: false)
            ->assertSee('GitHub')
            ->assertDontSee('GitLab');
    }

    public function test_github_login_links_an_existing_active_account_by_email(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.test']);
        $this->fakeGithubUser(id: '42', email: 'ada@example.test');

        $this->oauthCallback()->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas(SocialiteUser::class, ['user_id' => $user->id, 'provider' => 'github', 'provider_id' => '42']);
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::OauthAccountLinked, 'user_id' => $user->id]);
    }

    public function test_github_login_never_creates_accounts(): void
    {
        $this->fakeGithubUser(id: '42', email: 'stranger@example.test');

        $this->oauthCallback()->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseCount(User::class, 0);
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::OauthLoginRejected, 'email' => 'stranger@example.test']);
    }

    public function test_github_login_is_rejected_for_inactive_accounts(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'ada@example.test']);
        SocialiteUser::createForProvider('github', $this->oauthUser('42', 'ada@example.test'), $user);
        $this->fakeGithubUser(id: '42', email: 'ada@example.test');

        $this->oauthCallback()->assertRedirect('/login');

        $this->assertGuest();
    }

    private function oauthCallback(): TestResponse
    {
        return $this->get('/oauth/callback/github?'.http_build_query(['state' => PanelFromUrlQuery::encrypt('admin')]));
    }

    private function fakeGithubUser(string $id, string $email): void
    {
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($this->oauthUser($id, $email));

        Socialite::shouldReceive('driver')->with('github')->andReturn($driver);
    }

    private function oauthUser(string $id, string $email): OauthUser
    {
        return (new OauthUser)->map(['id' => $id, 'email' => $email, 'name' => 'Ada', 'nickname' => 'ada']);
    }
}
