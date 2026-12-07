<?php

namespace Tests\Feature;

use App\Enums\ProjectRole;
use App\Enums\SecurityEventType;
use App\Enums\UserRole;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\Resources\Organizations\Pages\CreateOrganization;
use App\Filament\Resources\Organizations\Pages\EditOrganization;
use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Models\ApiToken;
use App\Models\ConfigObject;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owners_manage_only_projects_of_their_organizations(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $own = Project::factory()->for(Organization::factory()->withOwner($owner))->create();
        $foreign = Project::factory()->create();

        $this->assertTrue($owner->can('view', $own));
        $this->assertTrue($owner->can('update', $own));
        $this->assertTrue($owner->can('delete', $own));
        $this->assertFalse($owner->can('view', $foreign));
        $this->assertFalse($owner->can('update', $foreign));
        $this->assertFalse($owner->can('delete', $foreign));
        $this->assertTrue($owner->can('update', ConfigObject::factory()->for($own)->create()));
        $this->assertFalse($owner->can('view', ConfigObject::factory()->for($foreign)->create()));
        $this->assertSame([$own->id], Project::query()->accessibleBy($owner)->pluck('id')->all());

        $this->actingAs($owner);
        Livewire::test(ListProjects::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$foreign]);
    }

    public function test_super_admins_see_and_manage_all_projects(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $projects = Project::factory()->count(2)->create();

        foreach ($projects as $project) {
            $this->assertTrue($superAdmin->can('update', $project));
        }

        $this->assertCount(2, Project::query()->accessibleBy($superAdmin)->get());
    }

    public function test_global_admins_without_organization_cannot_create_projects(): void
    {
        $globalAdmin = User::factory()->globalAdmin()->create();
        Project::factory()->create();

        $this->assertFalse($globalAdmin->can('create', Project::class));
        $this->assertSame([], Project::query()->accessibleBy($globalAdmin)->pluck('id')->all());
    }

    public function test_owners_create_projects_only_in_their_organizations(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $own = Organization::factory()->withOwner($owner)->create();
        $foreign = Organization::factory()->create();
        $this->actingAs($owner);

        // A submitted organization is ignored; the project lands in the active one.
        Livewire::test(CreateProject::class)
            ->set('data.organization_id', $foreign->id)
            ->fillForm(['name' => 'Own', 'slug' => 'own'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($own->id, Project::where('slug', 'own')->sole()->organization_id);
    }

    public function test_demoted_owners_lose_their_rights(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $project = Project::factory()->for(Organization::factory()->withOwner($owner))->create();

        $owner->update(['role' => UserRole::User]);

        $this->assertFalse($owner->can('view', $project));
        $this->assertFalse($owner->can('create', Project::class));
    }

    public function test_project_memberships_work_across_organizations(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        Organization::factory()->withOwner($owner)->create();
        $foreign = Project::factory()->withMember($owner, ProjectRole::Admin)->create();
        $reader = User::factory()->create();
        $readable = Project::factory()->withMember($reader)->create();

        $this->assertTrue($owner->can('update', $foreign));
        $this->assertTrue($reader->can('view', $readable));
        $this->assertFalse($reader->can('update', $readable));
    }

    public function test_user_tokens_follow_organization_ownership(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $project = Project::factory()->for(Organization::factory()->withOwner($owner))->create();
        $token = ApiToken::factory()->for($project)->create(['user_id' => $owner->id]);
        $this->assertTrue($token->ownerMayUseApi());

        $project->organization->owners()->detach($owner);

        $this->assertFalse($token->fresh()->ownerMayUseApi());
    }

    public function test_only_super_admins_create_organizations_and_assign_owners(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $owner = User::factory()->globalAdmin()->create();
        $this->actingAs($superAdmin);

        Livewire::test(CreateOrganization::class)
            ->fillForm(['name' => 'ACME', 'slug' => 'acme', 'owners' => [$owner->id]])
            ->call('create')
            ->assertHasNoFormErrors();

        $organization = Organization::where('name', 'ACME')->sole();
        $this->assertSame('acme', $organization->slug);
        $this->assertTrue($owner->ownsOrganization($organization));
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::OrganizationCreated, 'user_id' => $superAdmin->id]);
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => SecurityEventType::OwnerAdded, 'user_id' => $superAdmin->id]);

        $this->assertFalse($owner->can('create', Organization::class));
        $this->assertFalse($owner->can('update', $organization));
        $this->assertTrue($owner->can('view', $organization));

        $this->actingAs($owner)->get(OrganizationResource::getUrl('create'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(OrganizationResource::getUrl('index'))->assertForbidden();
    }

    public function test_organization_slug_is_short_unique_and_fixed(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $existing = Organization::factory()->create(['slug' => 'bws']);

        foreach (['' => 'required', 'toolong' => 'max', 'Ab-1' => 'regex', 'bws' => 'unique'] as $slug => $rule) {
            Livewire::test(CreateOrganization::class)
                ->fillForm(['name' => 'New '.$rule, 'slug' => $slug])
                ->call('create')
                ->assertHasFormErrors(['slug' => $rule]);
        }

        Livewire::test(EditOrganization::class, ['record' => $existing->getKey()])
            ->assertFormFieldDisabled('slug');
    }

    public function test_owners_only_list_their_organizations(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $own = Organization::factory()->withOwner($owner)->create();
        $foreign = Organization::factory()->create();
        $this->actingAs($owner);

        Livewire::test(ListOrganizations::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$foreign]);
    }

    public function test_organizations_with_projects_cannot_be_deleted(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $empty = Organization::factory()->create();
        $used = Project::factory()->create()->organization;

        $this->assertTrue($superAdmin->can('delete', $empty));
        $this->assertFalse($superAdmin->can('delete', $used));
    }
}
