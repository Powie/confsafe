<?php

namespace Tests\Feature;

use App\Filament\Resources\ConfigObjects\Pages\CreateConfigObject;
use App\Filament\Resources\ConfigObjects\Pages\EditConfigObject;
use App\Filament\Resources\ConfigObjects\Pages\ListConfigObjects;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\ConfigObjectsRelationManager;
use App\Filament\Widgets\ConfsafeStatsOverview;
use App\Livewire\OrganizationSwitcher;
use App\Models\ConfigObject;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrganizationSwitcherTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Organization $acme;

    private Organization $globex;

    private Project $acmeProject;

    private Project $globexProject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->superAdmin()->create();
        $this->acme = Organization::factory()->create(['name' => 'ACME']);
        $this->globex = Organization::factory()->create(['name' => 'Globex']);
        $this->acmeProject = Project::factory()->for($this->acme)->create();
        $this->globexProject = Project::factory()->for($this->globex)->create();
        $this->actingAs($this->superAdmin);
    }

    public function test_switcher_is_rendered_in_the_sidebar(): void
    {
        $this->get(ListProjects::getUrl())
            ->assertOk()
            ->assertSeeHtml('id="organization-switcher"');
    }

    public function test_first_visible_organization_is_active_by_default(): void
    {
        $this->assertSame($this->acme->id, CurrentOrganization::id());
        $this->assertSame($this->acme->id, session(CurrentOrganization::SESSION_KEY));

        Livewire::test(ListProjects::class)
            ->assertCanSeeTableRecords([$this->acmeProject])
            ->assertCanNotSeeTableRecords([$this->globexProject]);
    }

    public function test_selection_filters_projects_objects_and_dashboard(): void
    {
        $acmeObject = ConfigObject::factory()->for($this->acmeProject)->create();
        $globexObject = ConfigObject::factory()->for($this->globexProject)->create();

        Livewire::test(OrganizationSwitcher::class)
            ->assertSee('ACME')
            ->assertSee('Globex')
            ->set('organization', (string) $this->globex->id)
            ->assertRedirect();

        $this->assertSame($this->globex->id, CurrentOrganization::id());

        Livewire::test(ListProjects::class)
            ->assertCanSeeTableRecords([$this->globexProject])
            ->assertCanNotSeeTableRecords([$this->acmeProject]);

        Livewire::test(ListConfigObjects::class)
            ->assertCanSeeTableRecords([$globexObject])
            ->assertCanNotSeeTableRecords([$acmeObject]);

        Livewire::test(ConfsafeStatsOverview::class)
            ->assertSeeInOrder([__('Projects'), '1', __('Environments')]);
    }

    public function test_opening_a_record_switches_to_its_organization(): void
    {
        $globexObject = ConfigObject::factory()->for($this->globexProject)->create();
        CurrentOrganization::set($this->acme->id);

        $this->get(ViewProject::getUrl(['record' => $this->globexProject]))->assertOk();
        $this->assertSame($this->globex->id, CurrentOrganization::id());

        CurrentOrganization::set($this->acme->id);
        Livewire::test(EditConfigObject::class, ['record' => $globexObject->getKey()])
            ->assertNotified(__('Switched to organization :name', ['name' => 'Globex']));
        $this->assertSame($this->globex->id, CurrentOrganization::id());

        Livewire::test(ConfigObjectsRelationManager::class, ['ownerRecord' => $this->globexProject, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$globexObject]);
    }

    public function test_projects_are_created_in_the_active_organization(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $this->acme->owners()->attach($owner);
        $this->globex->owners()->attach($owner);
        $this->actingAs($owner);
        CurrentOrganization::set($this->globex->id);

        Livewire::test(CreateProject::class)
            ->fillForm(['name' => 'New', 'slug' => 'new'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($this->globex->id, Project::where('slug', 'new')->sole()->organization_id);
    }

    public function test_project_slugs_are_unique_within_the_active_organization(): void
    {
        CurrentOrganization::set($this->globex->id);

        Livewire::test(CreateProject::class)
            ->fillForm(['name' => 'Taken', 'slug' => $this->globexProject->slug])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);

        Livewire::test(CreateProject::class)
            ->fillForm(['name' => 'Same slug, other organization', 'slug' => $this->acmeProject->slug])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(2, Project::where('slug', $this->acmeProject->slug)->count());
    }

    public function test_projects_are_not_moved_into_an_organization_with_the_same_slug(): void
    {
        $third = Organization::factory()->create(['name' => 'Initech']);
        Project::factory()->for($third)->create(['slug' => $this->acmeProject->slug]);

        Livewire::test(EditProject::class, ['record' => $this->acmeProject->getKey()])
            ->mountAction('move')
            ->assertFormFieldExists('organization_id', fn ($field): bool => array_keys($field->getOptions()) === [$this->globex->id]);
    }

    public function test_objects_are_created_only_in_projects_of_the_active_organization(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $this->acme->owners()->attach($owner);
        $this->globex->owners()->attach($owner);
        $this->actingAs($owner);
        CurrentOrganization::set($this->acme->id);

        Livewire::test(CreateConfigObject::class)
            ->fillForm(['project_id' => $this->globexProject->id, 'name' => 'FOREIGN', 'type' => 'parameter', 'value' => 'x'])
            ->call('create')
            ->assertHasFormErrors(['project_id']);

        Livewire::withQueryParams(['project' => $this->globexProject->id])
            ->test(CreateConfigObject::class)
            ->assertSchemaStateSet(['project_id' => $this->globexProject->id]);

        $this->assertSame($this->globex->id, CurrentOrganization::id());
    }

    public function test_owners_cannot_create_projects_in_an_organization_they_only_see(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $this->acme->owners()->attach($owner);
        $this->globexProject->members()->attach($owner);
        $this->actingAs($owner);

        CurrentOrganization::set($this->globex->id);
        $this->assertFalse($owner->can('create', Project::class));

        CurrentOrganization::set($this->acme->id);
        $this->assertTrue($owner->can('create', Project::class));
    }

    public function test_only_super_admins_move_projects(): void
    {
        Livewire::test(EditProject::class, ['record' => $this->acmeProject->getKey()])
            ->callAction('move', ['organization_id' => $this->globex->id]);

        $this->assertSame($this->globex->id, $this->acmeProject->fresh()->organization_id);

        $owner = User::factory()->globalAdmin()->create();
        $this->globex->owners()->attach($owner);
        $this->actingAs($owner);

        Livewire::test(EditProject::class, ['record' => $this->acmeProject->getKey()])
            ->assertActionHidden('move');
    }

    public function test_an_invisible_selection_falls_back_to_a_visible_organization(): void
    {
        $reader = User::factory()->create();
        $this->acmeProject->members()->attach($reader);
        $this->actingAs($reader);

        CurrentOrganization::set($this->globex->id);
        $this->assertSame($this->acme->id, CurrentOrganization::id());

        Livewire::test(OrganizationSwitcher::class)
            ->assertDontSee('Globex')
            ->set('organization', (string) $this->globex->id);

        $this->assertSame($this->acme->id, CurrentOrganization::id());
    }

    public function test_switcher_lists_only_visible_organizations(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $this->acme->owners()->attach($owner);
        $this->actingAs($owner);

        Livewire::test(OrganizationSwitcher::class)
            ->assertSee('ACME')
            ->assertDontSee('Globex');

        $this->globexProject->members()->attach($owner);

        Livewire::test(OrganizationSwitcher::class)
            ->assertSee('ACME')
            ->assertSee('Globex');
    }

    public function test_users_without_organization_see_no_switcher(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertNull(CurrentOrganization::id());
        Livewire::test(OrganizationSwitcher::class)->assertDontSeeHtml('<select');
    }
}
