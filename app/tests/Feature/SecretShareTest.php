<?php

namespace Tests\Feature;

use App\Enums\ObjectType;
use App\Enums\ProjectRole;
use App\Enums\SecurityEventType;
use App\Filament\Resources\ConfigObjects\Pages\ViewConfigObject;
use App\Filament\Resources\ConfigObjects\RelationManagers\SharesRelationManager;
use App\Models\ConfigObject;
use App\Models\Project;
use App\Models\SecretShare;
use App\Models\SecurityEvent;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SecretShareTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ConfigObject $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $project = Project::factory()->withMember($this->admin, ProjectRole::Admin)->create();
        $this->secret = ConfigObject::factory()->for($project)->type(ObjectType::Secret)->withContent('shared-secret-value')->create();
    }

    public function test_link_can_be_viewed_exactly_once(): void
    {
        [$share, $token] = SecretShare::issue($this->secret->latestVersion, 24, $this->admin);

        $this->assertStringNotContainsString('shared-secret-value', (string) SecretShare::find($share->id)->getRawOriginal('content'));

        // Opening the link does not use it up (link previews only GET).
        $this->get("/share/{$token}")->assertOk()->assertDontSee('shared-secret-value');
        $this->get("/share/{$token}")->assertOk();

        $this->post("/share/{$token}")
            ->assertOk()
            ->assertSee('shared-secret-value')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->post("/share/{$token}")->assertStatus(410)->assertDontSee('shared-secret-value');
        $this->get("/share/{$token}")->assertSee(__('Link not available'));

        $share->refresh();
        $this->assertNotNull($share->consumed_at);
        $this->assertNull($share->content);
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::ShareViewed]);
    }

    public function test_expired_revoked_and_unknown_links_reveal_nothing(): void
    {
        [, $expired] = SecretShare::issue($this->secret->latestVersion, 1, $this->admin);
        [$revokedShare, $revoked] = SecretShare::issue($this->secret->latestVersion, 1, $this->admin);
        $revokedShare->revoke();

        $this->travel(2)->hours();

        $this->post("/share/{$expired}")->assertStatus(410)->assertDontSee('shared-secret-value');
        $this->post("/share/{$revoked}")->assertStatus(410);
        $this->post('/share/not-a-real-token')->assertStatus(410);
        $this->assertNull($revokedShare->refresh()->content);
    }

    public function test_expired_links_are_pruned(): void
    {
        SecretShare::issue($this->secret->latestVersion, 1, $this->admin);
        SecretShare::issue($this->secret->latestVersion, 24, $this->admin);

        $this->travel(2)->hours();
        $this->artisan('model:prune', ['--model' => SecretShare::class]);

        $this->assertSame(1, SecretShare::count());
    }

    public function test_admin_creates_a_link_in_the_ui_and_revokes_it(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ViewConfigObject::class, ['record' => $this->secret->getRouteKey()])
            ->callAction('share', ['hours' => 4])
            ->assertHasNoActionErrors()
            ->assertActionMounted('shareLink');

        $share = SecretShare::sole();
        $this->assertEqualsWithDelta(now()->addHours(4)->timestamp, $share->expires_at->timestamp, 5);
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::ShareCreated, 'user_id' => $this->admin->id]);

        Livewire::test(SharesRelationManager::class, ['ownerRecord' => $this->secret, 'pageClass' => ViewConfigObject::class])
            ->callAction(TestAction::make('revoke')->table($share));

        $this->assertNotNull($share->refresh()->revoked_at);
    }

    public function test_readers_cannot_share_secrets(): void
    {
        $reader = User::factory()->create();
        $this->secret->project->members()->attach($reader, ['role' => ProjectRole::Reader]);
        $this->actingAs($reader);

        Livewire::test(ViewConfigObject::class, ['record' => $this->secret->getRouteKey()])
            ->assertActionHidden('share');

        $this->assertFalse(SharesRelationManager::canViewForRecord($this->secret, ViewConfigObject::class));
    }

    public function test_share_pages_are_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->get('/share/guess-'.$i);
        }

        $this->get('/share/guess-21')->assertStatus(429);
    }
}
