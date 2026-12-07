<?php

namespace Tests\Feature;

use App\Enums\ProjectRole;
use App\Enums\SecurityEventType;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\ApiAccessLogsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\ApiTokensRelationManager;
use App\Models\ApiToken;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\Project;
use App\Models\SecurityEvent;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TokenManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $reader;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->reader = User::factory()->create();
        $this->project = Project::factory()
            ->withMember($this->admin, ProjectRole::Admin)
            ->withMember($this->reader, ProjectRole::Reader)
            ->create(['slug' => 'foo']);
    }

    public function test_admin_creates_a_project_token_that_is_shown_once_and_works(): void
    {
        ConfigObject::factory()->for($this->project)->withContent('value')->create(['name' => 'NAME']);
        $this->actingAs($this->admin);

        $component = Livewire::test(ApiTokensRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('createToken')->table(), ['name' => 'ci', 'kind' => 'project', 'expires_at' => now()->addMonth()])
            ->assertHasNoActionErrors();

        $plainText = $component->get('issuedToken');
        $token = ApiToken::sole();

        $this->assertStringStartsWith('cmp-', $plainText);
        $this->assertNull($token->user_id);
        $this->assertNotSame($plainText, $token->token_hash);
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::TokenCreated, 'user_id' => $this->admin->id]);

        $component->call('dismissIssuedToken')->assertSet('issuedToken', null);

        $this->withToken($plainText)->getJson('/api/v1/objects/'.$this->project->organization->slug.'.foo.NAME')->assertOk()->assertJson(['content' => 'value']);
    }

    public function test_user_and_environment_tokens(): void
    {
        $dev = Environment::factory()->for($this->project)->create(['slug' => 'dev']);
        $this->actingAs($this->admin);

        $plainText = Livewire::test(ApiTokensRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('createToken')->table(), ['name' => 'mine', 'kind' => 'user', 'environment_id' => $dev->id, 'expires_at' => null])
            ->assertHasNoActionErrors()
            ->get('issuedToken');

        $token = ApiToken::sole();

        $this->assertStringStartsWith('cmu-', $plainText);
        $this->assertSame($this->admin->id, $token->user_id);
        $this->assertSame($dev->id, $token->environment_id);
        $this->assertNull($token->expires_at);
    }

    public function test_token_names_are_validated(): void
    {
        ApiToken::issue(['name' => 'ci', 'project_id' => $this->project->id]);
        $this->actingAs($this->admin);

        foreach (['ci' => 'unique', 'Not-Valid' => 'regex'] as $name => $rule) {
            Livewire::test(ApiTokensRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
                ->callAction(TestAction::make('createToken')->table(), ['name' => $name, 'kind' => 'project'])
                ->assertHasActionErrors(['name' => $rule]);
        }
    }

    public function test_admin_revokes_a_token(): void
    {
        [$token, $plainText] = ApiToken::issue(['name' => 'ci', 'project_id' => $this->project->id]);
        $this->actingAs($this->admin);

        Livewire::test(ApiTokensRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('revoke')->table($token));

        $this->assertTrue($token->refresh()->isRevoked());
        $this->assertSame($this->admin->id, $token->revoked_by);
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::TokenRevoked]);
        $this->withToken($plainText)->getJson('/api/v1/token')->assertUnauthorized();
    }

    public function test_readers_see_neither_tokens_nor_api_access(): void
    {
        $this->assertFalse(ApiTokensRelationManager::canViewForRecord($this->project, ViewProject::class));

        $this->actingAs($this->reader);

        $this->assertFalse(ApiTokensRelationManager::canViewForRecord($this->project, ViewProject::class));
        $this->assertFalse(ApiAccessLogsRelationManager::canViewForRecord($this->project, ViewProject::class));

        $this->actingAs($this->admin);

        $this->assertTrue(ApiTokensRelationManager::canViewForRecord($this->project, ViewProject::class));
        $this->assertTrue(ApiAccessLogsRelationManager::canViewForRecord($this->project, ViewProject::class));
    }
}
