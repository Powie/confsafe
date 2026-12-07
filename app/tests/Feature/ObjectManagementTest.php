<?php

namespace Tests\Feature;

use App\Enums\ObjectType;
use App\Enums\ProjectRole;
use App\Enums\SecurityEventType;
use App\Filament\Resources\ConfigObjects\ConfigObjectResource;
use App\Filament\Resources\ConfigObjects\Pages\CreateConfigObject;
use App\Filament\Resources\ConfigObjects\Pages\EditConfigObject;
use App\Filament\Resources\ConfigObjects\Pages\ViewConfigObject;
use App\Filament\Resources\ConfigObjects\RelationManagers\VersionsRelationManager;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\RelationManagers\MembersRelationManager;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\Project;
use App\Models\SecurityEvent;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ObjectManagementTest extends TestCase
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

    public function test_project_admin_creates_a_secret_as_encrypted_version_1(): void
    {
        $dev = Environment::factory()->for($this->project)->create(['slug' => 'dev']);
        $this->actingAs($this->admin);

        Livewire::test(CreateConfigObject::class)
            ->fillForm([
                'project_id' => $this->project->id,
                'environment_id' => $dev->id,
                'name' => 'ADMIN_PASSWORD',
                'type' => ObjectType::Secret,
                'content_value' => 'admin123-but-longer',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $object = ConfigObject::sole();

        $this->assertSame($this->project->organization->slug.'.foo.dev.ADMIN_PASSWORD', $object->address());
        $this->assertSame(1, $object->current_version);
        $this->assertTrue($object->latestVersion->is_encrypted);
        $this->assertSame('admin123-but-longer', $object->latestVersion->plaintext());
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::ObjectCreated, 'user_id' => $this->admin->id]);
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::ObjectVersionCreated, 'user_id' => $this->admin->id]);
    }

    public function test_lists_are_created_from_key_value_lines_and_secret_lists_are_encrypted(): void
    {
        $this->actingAs($this->admin);

        foreach ([ObjectType::ParameterList, ObjectType::SecretList] as $type) {
            Livewire::test(CreateConfigObject::class)
                ->fillForm([
                    'project_id' => $this->project->id,
                    'name' => 'DB_'.strtoupper($type->value),
                    'type' => $type,
                    'content_text' => "# database\nHOST=db.local\nPASSWORD=\"p a ss\"\n",
                ])
                ->call('create')
                ->assertHasNoFormErrors();
        }

        $parameterList = ConfigObject::where('type', ObjectType::ParameterList)->sole();
        $secretList = ConfigObject::where('type', ObjectType::SecretList)->sole();

        $this->assertFalse($parameterList->latestVersion->is_encrypted);
        $this->assertTrue($secretList->latestVersion->is_encrypted);
        $this->assertSame("# database\nHOST=db.local\nPASSWORD=\"p a ss\"\n", $secretList->latestVersion->plaintext());
    }

    public function test_invalid_list_content_is_rejected(): void
    {
        $this->actingAs($this->admin);

        foreach ([
            "HOST=a\nno separator",
            "HOST=a\nHOST=b",
            '# only a comment',
            'K'.str_repeat('x', 61).'=too-long-with-prefix',
        ] as $content) {
            Livewire::test(CreateConfigObject::class)
                ->fillForm([
                    'project_id' => $this->project->id,
                    'name' => 'DB',
                    'type' => ObjectType::ParameterList,
                    'content_text' => $content,
                ])
                ->call('create')
                ->assertHasFormErrors(['content_text']);
        }

        $this->assertSame(0, ConfigObject::count());
    }

    public function test_secret_lists_are_not_prefilled_and_empty_content_keeps_the_version(): void
    {
        $object = ConfigObject::factory()->for($this->project)->type(ObjectType::SecretList)->withContent('PASSWORD=x')->create(['name' => 'DB']);
        $this->actingAs($this->admin);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->assertFormSet(['content_text' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, $object->refresh()->current_version);
    }

    public function test_config_file_and_binary_objects_can_be_created(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateConfigObject::class)
            ->fillForm([
                'project_id' => $this->project->id,
                'name' => 'envfile1',
                'type' => ObjectType::ConfigFile,
                'content_text' => "APP_URL=https://example.test\nADMINPASS=##ADMIN_PASS##",
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertStringContainsString('##ADMIN_PASS##', ConfigObject::where('name', 'envfile1')->sole()->latestVersion->plaintext());
    }

    public function test_names_must_be_unique_and_valid(): void
    {
        ConfigObject::factory()->for($this->project)->create(['name' => 'API_URL']);
        $this->actingAs($this->admin);

        Livewire::test(CreateConfigObject::class)
            ->fillForm(['project_id' => $this->project->id, 'name' => 'API_URL', 'type' => ObjectType::Parameter, 'content_value' => 'x'])
            ->call('create')
            ->assertHasFormErrors(['name']);

        Livewire::test(CreateConfigObject::class)
            ->fillForm(['project_id' => $this->project->id, 'name' => 'has space', 'type' => ObjectType::Parameter, 'content_value' => 'x'])
            ->call('create')
            ->assertHasFormErrors(['name' => 'regex']);
    }

    public function test_objects_can_be_renamed_without_a_new_version(): void
    {
        $object = ConfigObject::factory()->for($this->project)->type(ObjectType::Secret)->withContent('first-secret')->create(['name' => 'OLD_NAME']);
        ConfigObject::factory()->for($this->project)->create(['name' => 'TAKEN']);
        $this->actingAs($this->admin);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->fillForm(['name' => 'TAKEN'])
            ->call('save')
            ->assertHasFormErrors(['name']);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->fillForm(['name' => 'NEW_NAME'])
            ->call('save')
            ->assertHasNoFormErrors();

        $object->refresh();
        $this->assertSame('NEW_NAME', $object->name);
        $this->assertSame(1, $object->current_version);
        $this->assertSame('first-secret', $object->latestVersion->plaintext());
    }

    public function test_objects_can_be_moved_between_project_wide_and_an_environment(): void
    {
        $dev = Environment::factory()->for($this->project)->create(['slug' => 'dev']);
        $object = ConfigObject::factory()->for($this->project)->type(ObjectType::Secret)->withContent('first-secret')->create(['name' => 'DB_PASSWORD']);
        ConfigObject::factory()->for($this->project)->create(['name' => 'TAKEN', 'environment_id' => $dev->id]);
        $this->actingAs($this->admin);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->fillForm(['environment_id' => $dev->id, 'name' => 'TAKEN'])
            ->call('save')
            ->assertHasFormErrors(['name']);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->fillForm(['environment_id' => $dev->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $object->refresh();
        $this->assertSame($dev->id, $object->environment_id);
        $this->assertSame(1, $object->current_version);
        $this->assertSame('first-secret', $object->latestVersion->plaintext());

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->fillForm(['environment_id' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($object->refresh()->environment_id);
    }

    public function test_objects_cannot_be_moved_to_an_environment_of_another_project(): void
    {
        $foreign = Environment::factory()->create();
        $object = ConfigObject::factory()->for($this->project)->create(['name' => 'API_URL']);
        $this->actingAs($this->admin);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->fillForm(['environment_id' => $foreign->id])
            ->call('save')
            ->assertHasFormErrors(['environment_id']);

        $this->assertNull($object->refresh()->environment_id);
    }

    public function test_renaming_a_secret_list_keeps_its_keys_valid(): void
    {
        $object = ConfigObject::factory()->for($this->project)->type(ObjectType::SecretList)->withContent("HOST=db\nPASSWORD=secret")->create(['name' => 'DB']);
        $this->actingAs($this->admin);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->fillForm(['name' => str_repeat('A', 60)])
            ->call('save')
            ->assertHasFormErrors(['name']);

        $this->assertSame('DB', $object->refresh()->name);
    }

    public function test_readers_cannot_create_objects_or_use_foreign_projects(): void
    {
        $this->actingAs($this->reader)
            ->get(ConfigObjectResource::getUrl('create'))
            ->assertForbidden();

        $other = Project::factory()->create();
        $this->actingAs($this->admin);

        Livewire::test(CreateConfigObject::class)
            ->fillForm(['project_id' => $other->id, 'name' => 'X', 'type' => ObjectType::Parameter, 'content_value' => 'x'])
            ->call('create')
            ->assertHasFormErrors(['project_id']);

        $this->assertDatabaseCount(ConfigObject::class, 0);
    }

    public function test_editing_content_creates_a_new_version_only_when_changed(): void
    {
        $object = ConfigObject::factory()->for($this->project)->type(ObjectType::Secret)->withContent('first-secret')->create();
        $this->actingAs($this->admin);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->assertFormSet(['content_value' => null])
            ->fillForm(['description' => 'only metadata'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, $object->refresh()->current_version);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->fillForm(['content_value' => 'second-secret'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(2, $object->refresh()->current_version);
        $this->assertSame('second-secret', $object->latestVersion->plaintext());
    }

    public function test_parameters_are_prefilled_and_unchanged_content_adds_no_version(): void
    {
        $object = ConfigObject::factory()->for($this->project)->withContent('https://example.test')->create();
        $this->actingAs($this->admin);

        Livewire::test(EditConfigObject::class, ['record' => $object->getRouteKey()])
            ->assertFormSet(['content_value' => 'https://example.test'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, $object->refresh()->current_version);
    }

    public function test_readers_see_parameters_but_not_secrets(): void
    {
        $parameter = ConfigObject::factory()->for($this->project)->withContent('visible-value')->create();
        $secret = ConfigObject::factory()->for($this->project)->type(ObjectType::Secret)->withContent('hidden-value')->create();
        $this->actingAs($this->reader);

        $this->get(ConfigObjectResource::getUrl('view', ['record' => $parameter]))
            ->assertOk()
            ->assertSee('visible-value');

        $this->get(ConfigObjectResource::getUrl('view', ['record' => $secret]))
            ->assertOk()
            ->assertDontSee('hidden-value');

        Livewire::test(ViewConfigObject::class, ['record' => $secret->getRouteKey()])
            ->assertActionHidden('reveal')
            ->assertActionHidden('edit');

        $this->get(ConfigObjectResource::getUrl('edit', ['record' => $secret]))->assertForbidden();
    }

    public function test_revealing_a_secret_is_logged(): void
    {
        $secret = ConfigObject::factory()->for($this->project)->type(ObjectType::Secret)->withContent('hidden-value')->create();
        $this->actingAs($this->admin);

        Livewire::test(ViewConfigObject::class, ['record' => $secret->getRouteKey()])
            ->mountAction('reveal')
            ->assertMountedActionModalSee('hidden-value');

        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::ObjectContentRevealed, 'user_id' => $this->admin->id]);
    }

    public function test_outsiders_cannot_see_projects_or_objects(): void
    {
        $outsider = User::factory()->create();
        $object = ConfigObject::factory()->for($this->project)->withContent('value')->create();
        $this->actingAs($outsider);

        $this->get(ConfigObjectResource::getUrl('view', ['record' => $object]))->assertNotFound();
        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))->assertNotFound();
        $this->get(ProjectResource::getUrl('index'))->assertOk()->assertDontSee($this->project->name);
    }

    public function test_restoring_a_version_creates_a_new_version(): void
    {
        $object = ConfigObject::factory()->for($this->project)->withContent('one')->create();
        $object->addVersion('two');
        $first = $object->versions()->where('version', 1)->sole();
        $this->actingAs($this->admin);

        Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $object, 'pageClass' => ViewConfigObject::class])
            ->callAction(TestAction::make('restore')->table($first));

        $this->assertSame(3, $object->refresh()->current_version);
        $this->assertSame('one', $object->latestVersion->plaintext());
        $this->assertSame(1, $object->latestVersion->restored_from_version);
    }

    public function test_readers_cannot_restore_versions(): void
    {
        $object = ConfigObject::factory()->for($this->project)->withContent('one')->create();
        $object->addVersion('two');
        $this->actingAs($this->reader);

        Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $object, 'pageClass' => ViewConfigObject::class])
            ->assertActionHidden(TestAction::make('restore')->table($object->versions()->where('version', 1)->sole()));
    }

    public function test_project_admin_adds_members_and_readers_cannot(): void
    {
        $newcomer = User::factory()->create();
        $this->actingAs($this->admin);

        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('attach')->table(), ['recordId' => $newcomer->id, 'role' => ProjectRole::Reader->value])
            ->assertHasNoActionErrors();

        $this->assertSame(ProjectRole::Reader, $this->project->roleFor($newcomer));
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::MemberAdded, 'user_id' => $this->admin->id]);

        $this->actingAs($this->reader);

        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertActionHidden(TestAction::make('attach')->table());
    }
}
