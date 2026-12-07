<?php

namespace Tests\Feature;

use App\Enums\SecurityEventType;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\Resources\Organizations\Pages\EditOrganization;
use App\Models\ApiToken;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\ObjectVersion;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SecurityEvent;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrganizationDangerZoneTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['slug' => 'acme']);
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    public function test_super_admin_changes_the_key_and_addresses_follow(): void
    {
        $project = Project::factory()->for($this->organization)->create(['slug' => 'foo']);
        $object = ConfigObject::factory()->for($project)->withContent('x')->create(['name' => 'NAME']);

        Livewire::test(EditOrganization::class, ['record' => $this->organization->getKey()])
            ->callAction(TestAction::make('changeSlug')->schemaComponent('danger-zone-actions', schema: 'content'), ['slug' => 'bws'])
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertSame('bws', $this->organization->fresh()->slug);
        $this->assertSame('bws.foo.NAME', $object->fresh()->address());
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::OrganizationUpdated]);
        $this->assertSame(['slug_from' => 'acme', 'slug_to' => 'bws'], array_intersect_key(
            SecurityEvent::where('type', SecurityEventType::OrganizationUpdated)->sole()->context,
            ['slug_from' => null, 'slug_to' => null],
        ));
    }

    public function test_new_key_is_validated(): void
    {
        Organization::factory()->create(['slug' => 'taken']);

        foreach (['' => 'required', 'toolong' => 'max', 'A-1' => 'regex', 'taken' => 'unique', 'acme' => 'not_in'] as $slug => $rule) {
            Livewire::test(EditOrganization::class, ['record' => $this->organization->getKey()])
                ->callAction(TestAction::make('changeSlug')->schemaComponent('danger-zone-actions', schema: 'content'), ['slug' => $slug])
                ->assertHasFormErrors(['slug' => $rule]);
        }

        $this->assertSame('acme', $this->organization->fresh()->slug);
    }

    public function test_delete_requires_the_key_as_confirmation(): void
    {
        Livewire::test(EditOrganization::class, ['record' => $this->organization->getKey()])
            ->callAction(TestAction::make('deleteOrganization')->schemaComponent('danger-zone-actions', schema: 'content'), ['confirmation' => 'wrong'])
            ->assertHasFormErrors(['confirmation' => 'in']);

        $this->assertModelExists($this->organization);
    }

    public function test_delete_removes_the_organization_with_all_projects_and_objects(): void
    {
        $project = Project::factory()->for($this->organization)->create();
        $dev = Environment::factory()->for($project)->create();
        $object = ConfigObject::factory()->forEnvironment($dev)->withContent('secret')->create();
        ConfigObject::factory()->for($project)->withContent('project-wide')->create();
        ApiToken::issue(['name' => 'ci', 'project_id' => $project->id]);
        $otherProject = Project::factory()->create();

        Livewire::test(EditOrganization::class, ['record' => $this->organization->getKey()])
            ->callAction(TestAction::make('deleteOrganization')->schemaComponent('danger-zone-actions', schema: 'content'), ['confirmation' => 'acme'])
            ->assertHasNoFormErrors()
            ->assertRedirect(OrganizationResource::getUrl('index'));

        $this->assertModelMissing($this->organization);
        $this->assertModelMissing($project);
        $this->assertModelMissing($dev);
        $this->assertModelMissing($object);
        $this->assertSame(0, ObjectVersion::count());
        $this->assertSame(0, ApiToken::count());
        $this->assertModelExists($otherProject);
        $this->assertSame(2, SecurityEvent::where('type', SecurityEventType::ObjectDeleted)->count());
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::OrganizationDeleted]);
    }

    public function test_owners_do_not_see_the_danger_zone(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $this->organization->owners()->attach($owner);

        $this->assertFalse($owner->can('changeSlug', $this->organization));
        $this->assertFalse($owner->can('deleteWithProjects', $this->organization));
        $this->actingAs($owner)->get(OrganizationResource::getUrl('edit', ['record' => $this->organization]))->assertForbidden();
    }
}
