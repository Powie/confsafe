<?php

namespace Tests\Feature;

use App\Enums\ObjectType;
use App\Enums\ProjectRole;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\ObjectVersion;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class ProjectModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_environment_becomes_default_and_default_moves(): void
    {
        $project = Project::factory()->create();
        $dev = Environment::factory()->for($project)->create(['slug' => 'dev']);
        $prod = Environment::factory()->for($project)->create(['slug' => 'prod']);

        $this->assertTrue($dev->refresh()->is_default);
        $this->assertFalse($prod->refresh()->is_default);

        $prod->update(['is_default' => true]);

        $this->assertFalse($dev->refresh()->is_default);
        $this->assertTrue($project->defaultEnvironment->is($prod));
    }

    public function test_default_cannot_be_unset_directly_and_is_promoted_on_delete(): void
    {
        $project = Project::factory()->create();
        $dev = Environment::factory()->for($project)->create(['slug' => 'dev']);
        $prod = Environment::factory()->for($project)->create(['slug' => 'prod']);

        $dev->update(['is_default' => false]);
        $this->assertTrue($dev->refresh()->is_default);

        $dev->delete();
        $this->assertTrue($prod->refresh()->is_default);
    }

    public function test_versions_count_up_and_restore_creates_a_new_version(): void
    {
        $author = User::factory()->create();
        $object = ConfigObject::factory()->create();

        $first = $object->addVersion('one', $author);
        $object->addVersion('two', $author);
        $restored = $object->restoreVersion($first, $author);

        $this->assertSame([1, 2, 3], $object->versions()->orderBy('version')->pluck('version')->all());
        $this->assertSame(3, $object->refresh()->current_version);
        $this->assertSame('one', $restored->plaintext());
        $this->assertSame(1, $restored->restored_from_version);
        $this->assertSame('one', $object->latestVersion->plaintext());
    }

    public function test_sensitive_content_is_encrypted_at_rest(): void
    {
        $secret = ConfigObject::factory()->type(ObjectType::Secret)->create();
        $parameter = ConfigObject::factory()->type(ObjectType::Parameter)->create();

        $secretVersion = $secret->addVersion('s3cret-value');
        $parameterVersion = $parameter->addVersion('https://example.test');

        $this->assertTrue($secretVersion->is_encrypted);
        $this->assertStringNotContainsString('s3cret-value', ObjectVersion::find($secretVersion->id)->getRawOriginal('content'));
        $this->assertSame('s3cret-value', ObjectVersion::find($secretVersion->id)->plaintext());
        $this->assertFalse($parameterVersion->is_encrypted);
        $this->assertSame('https://example.test', $parameterVersion->plaintext());
    }

    public function test_secret_lists_are_encrypted_and_parameter_lists_are_not(): void
    {
        $secretList = ConfigObject::factory()->type(ObjectType::SecretList)->create()->addVersion('PASSWORD=s3cret-value');
        $parameterList = ConfigObject::factory()->type(ObjectType::ParameterList)->create()->addVersion('HOST=db.local');

        $this->assertTrue($secretList->is_encrypted);
        $this->assertStringNotContainsString('s3cret-value', ObjectVersion::find($secretList->id)->getRawOriginal('content'));
        $this->assertFalse($parameterList->is_encrypted);
    }

    public function test_binary_content_round_trips(): void
    {
        $binary = ConfigObject::factory()->type(ObjectType::Binary)->create();
        $bytes = random_bytes(256);

        $version = $binary->addVersion($bytes, filename: 'cert.p12');

        $this->assertSame(256, $version->size);
        $this->assertSame($bytes, ObjectVersion::find($version->id)->plaintext());
    }

    public function test_versions_are_immutable(): void
    {
        $version = ConfigObject::factory()->create()->addVersion('value');

        $this->expectException(LogicException::class);

        $version->forceFill(['version' => 9])->save();
    }

    public function test_names_are_unique_per_project_and_environment(): void
    {
        $environment = Environment::factory()->create();
        ConfigObject::factory()->create(['project_id' => $environment->project_id, 'name' => 'API_URL']);
        ConfigObject::factory()->forEnvironment($environment)->create(['name' => 'API_URL']);

        $this->expectException(UniqueConstraintViolationException::class);

        ConfigObject::factory()->create(['project_id' => $environment->project_id, 'name' => 'API_URL']);
    }

    public function test_project_slugs_are_unique_within_an_organization(): void
    {
        $organization = Organization::factory()->create();
        Project::factory()->for($organization)->create(['slug' => 'foo']);
        Project::factory()->create(['slug' => 'foo']);

        $this->expectException(UniqueConstraintViolationException::class);

        Project::factory()->for($organization)->create(['slug' => 'foo']);
    }

    public function test_validity_period(): void
    {
        $object = ConfigObject::factory()->create(['valid_from' => now()->subDay(), 'valid_until' => now()->addDay()]);
        $expired = ConfigObject::factory()->create(['valid_until' => now()->subMinute()]);
        $future = ConfigObject::factory()->create(['valid_from' => now()->addMinute()]);

        $this->assertTrue($object->isValidAt());
        $this->assertFalse($expired->isValidAt());
        $this->assertFalse($future->isValidAt());
        $this->assertSame([$object->id], ConfigObject::query()->validAt()->pluck('id')->all());
    }

    public function test_address_includes_environment_when_scoped(): void
    {
        $project = Project::factory()->for(Organization::factory()->create(['slug' => 'acme']))->create(['slug' => 'foo']);
        $dev = Environment::factory()->for($project)->create(['slug' => 'dev']);

        $this->assertSame('acme.foo.NAME', ConfigObject::factory()->for($project)->create(['name' => 'NAME'])->address());
        $this->assertSame('acme.foo.dev.ADMIN_USER', ConfigObject::factory()->forEnvironment($dev)->create(['name' => 'ADMIN_USER'])->address());
    }

    public function test_project_permissions_follow_membership(): void
    {
        $admin = User::factory()->create();
        $reader = User::factory()->create();
        $outsider = User::factory()->create();
        $owner = User::factory()->globalAdmin()->create();
        $project = Project::factory()
            ->for(Organization::factory()->withOwner($owner))
            ->withMember($admin, ProjectRole::Admin)
            ->withMember($reader)
            ->create();
        $secret = ConfigObject::factory()->for($project)->type(ObjectType::Secret)->create();
        $parameter = ConfigObject::factory()->for($project)->create();

        $this->assertTrue($admin->can('update', $project));
        $this->assertTrue($reader->can('view', $project));
        $this->assertFalse($reader->can('update', $project));
        $this->assertFalse($outsider->can('view', $project));
        $this->assertTrue($owner->can('update', $project));

        $this->assertTrue($reader->can('viewContent', $parameter));
        $this->assertFalse($reader->can('viewContent', $secret));
        $this->assertTrue($admin->can('viewContent', $secret));
        $this->assertFalse($outsider->can('view', $parameter));

        $this->assertSame([$project->id], Project::query()->accessibleBy($reader)->pluck('id')->all());
        $this->assertSame([], Project::query()->accessibleBy($outsider)->pluck('id')->all());
    }

    public function test_projects_with_objects_cannot_be_deleted(): void
    {
        $owner = User::factory()->globalAdmin()->create();
        $organization = Organization::factory()->withOwner($owner)->create();
        $empty = Project::factory()->for($organization)->create();
        $used = Project::factory()->for($organization)->create();
        ConfigObject::factory()->for($used)->create();

        $this->assertTrue($owner->can('delete', $empty));
        $this->assertFalse($owner->can('delete', $used));
    }
}
