<?php

namespace Tests\Feature;

use App\Enums\ObjectType;
use App\Enums\ProjectRole;
use App\Enums\SecurityEventType;
use App\Enums\TransferMode;
use App\Filament\Resources\ConfigObjects\Pages\CreateConfigObject;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\EnvironmentsRelationManager;
use App\Import\ObjectTransfer;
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

class ObjectTransferTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Environment $dev;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->project = Project::factory()->withMember($this->admin, ProjectRole::Admin)->create(['slug' => 'foo']);
        $this->dev = Environment::factory()->for($this->project)->create(['slug' => 'dev']);
    }

    public function test_import_modes(): void
    {
        $existing = ConfigObject::factory()->for($this->project)->withContent('old')->create(['name' => 'A']);
        $transfer = app(ObjectTransfer::class);

        $onlyNew = $transfer->importDotenv($this->project, null, "A=new\nB=b", ObjectType::Parameter, TransferMode::OnlyNew, $this->admin);
        $this->assertSame(['B'], $onlyNew->created);
        $this->assertArrayHasKey('A', $onlyNew->skipped);
        $this->assertSame('old', $existing->refresh()->latestVersion->plaintext());

        $update = $transfer->importDotenv($this->project, null, "A=new\nC=c", ObjectType::Parameter, TransferMode::UpdateExisting, $this->admin);
        $this->assertSame(['A'], $update->updated);
        $this->assertArrayHasKey('C', $update->skipped);
        $this->assertSame(2, $existing->refresh()->current_version);

        $overwrite = $transfer->importDotenv($this->project, null, "A=new\nB=b2\nC=c", ObjectType::Parameter, TransferMode::Overwrite, $this->admin);
        $this->assertSame(['A'], $overwrite->unchanged);
        $this->assertSame(['B'], $overwrite->updated);
        $this->assertSame(['C'], $overwrite->created);
        $this->assertSame(2, $existing->refresh()->current_version);

        $this->assertSame(3, SecurityEvent::where('type', SecurityEventType::DotenvImported)->count());
    }

    public function test_import_into_an_environment_as_secrets_keeps_existing_types(): void
    {
        ConfigObject::factory()->for($this->project)->forEnvironment($this->dev)->withContent('x')->create(['name' => 'URL']);

        $result = app(ObjectTransfer::class)->importDotenv($this->project, $this->dev, "DB_PASSWORD=s3cret\nURL=y\nbad line", ObjectType::Secret, TransferMode::Overwrite, $this->admin);

        $secret = ConfigObject::where('name', 'DB_PASSWORD')->sole();
        $this->assertSame($this->dev->id, $secret->environment_id);
        $this->assertSame(ObjectType::Secret, $secret->type);
        $this->assertTrue($secret->latestVersion->is_encrypted);
        $this->assertArrayHasKey('URL', $result->skipped);
        $this->assertSame(3, $result->errors[0]['line']);
    }

    public function test_copy_environment_modes(): void
    {
        $prod = Environment::factory()->for($this->project)->create(['slug' => 'prod']);
        $source = ConfigObject::factory()->for($this->project)->forEnvironment($this->dev)->type(ObjectType::Secret)->withContent('v1')->create(['name' => 'PASS', 'valid_until' => now()->addMonth()]);
        $source->addVersion('v2');
        ConfigObject::factory()->for($this->project)->forEnvironment($this->dev)->withContent('dev-url')->create(['name' => 'URL']);
        $target = ConfigObject::factory()->for($this->project)->forEnvironment($prod)->withContent('prod-url')->create(['name' => 'URL']);
        ApiToken::issue(['name' => 'devtoken', 'project_id' => $this->project->id, 'environment_id' => $this->dev->id]);

        $result = app(ObjectTransfer::class)->copyEnvironment($this->dev, $prod, TransferMode::OnlyNew, $this->admin);

        $this->assertSame(['PASS'], $result->created);
        $this->assertArrayHasKey('URL', $result->skipped);

        $copy = ConfigObject::where('environment_id', $prod->id)->where('name', 'PASS')->sole();
        $this->assertSame(1, $copy->current_version);
        $this->assertSame('v2', $copy->latestVersion->plaintext());
        $this->assertTrue($copy->latestVersion->is_encrypted);
        $this->assertEquals($source->valid_until, $copy->valid_until);
        $this->assertSame('prod-url', $target->refresh()->latestVersion->plaintext());
        $this->assertSame(0, ApiToken::where('environment_id', $prod->id)->count());

        app(ObjectTransfer::class)->copyEnvironment($this->dev, $prod, TransferMode::Overwrite, $this->admin);
        $this->assertSame('dev-url', $target->refresh()->latestVersion->plaintext());
        $this->assertSame(2, $target->current_version);
    }

    public function test_import_action_on_the_project_page(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ViewProject::class, ['record' => $this->project->getRouteKey()])
            ->callAction('importDotenv', [
                'environment_id' => $this->dev->id,
                'type' => ObjectType::Parameter->value,
                'mode' => TransferMode::OnlyNew->value,
                'content' => "APP_URL=https://example.test\nAPP_ENV=production",
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame(['APP_ENV', 'APP_URL'], ConfigObject::where('environment_id', $this->dev->id)->orderBy('name')->pluck('name')->all());
    }

    public function test_copy_action_creates_a_new_environment(): void
    {
        ConfigObject::factory()->for($this->project)->forEnvironment($this->dev)->withContent('x')->create(['name' => 'URL']);
        $this->actingAs($this->admin);

        Livewire::test(EnvironmentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('copy')->table($this->dev), [
                'target_id' => null,
                'new_name' => 'Staging',
                'new_slug' => 'staging',
                'mode' => TransferMode::OnlyNew->value,
            ])
            ->assertHasNoActionErrors();

        $staging = Environment::where('slug', 'staging')->sole();
        $this->assertSame('x', ConfigObject::where('environment_id', $staging->id)->sole()->latestVersion->plaintext());
    }

    public function test_readers_cannot_import_or_copy(): void
    {
        $reader = User::factory()->create();
        $this->project->members()->attach($reader, ['role' => ProjectRole::Reader]);
        $this->actingAs($reader);

        Livewire::test(ViewProject::class, ['record' => $this->project->getRouteKey()])
            ->assertActionHidden('importDotenv');

        Livewire::test(EnvironmentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertActionHidden(TestAction::make('copy')->table($this->dev));
    }

    public function test_generator_fills_the_secret_field(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(CreateConfigObject::class)
            ->fillForm(['project_id' => $this->project->id, 'name' => 'PASS', 'type' => ObjectType::Secret->value])
            ->callAction(TestAction::make('generateSecret')->schemaComponent('content_value'), ['length' => 20, 'groups' => ['digits']]);

        $this->assertMatchesRegularExpression('/^[0-9]{20}$/', $component->get('data.content_value'));
    }
}
