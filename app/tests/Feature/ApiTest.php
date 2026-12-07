<?php

namespace Tests\Feature;

use App\Enums\ObjectType;
use App\Enums\ProjectRole;
use App\Models\ApiAccessLog;
use App\Models\ApiToken;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Environment $dev;

    private Environment $prod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->for(Organization::factory()->create(['slug' => 'acme']))->create(['slug' => 'foo']);
        $this->dev = Environment::factory()->for($this->project)->create(['slug' => 'dev']);
        $this->prod = Environment::factory()->for($this->project)->create(['slug' => 'prod']);
    }

    public function test_project_value_is_returned_and_environment_value_wins(): void
    {
        $this->object('NAME', 'project-value');
        $this->object('ADMIN_USER', 'project-admin');
        $this->object('ADMIN_USER', 'dev-admin', $this->dev);
        $token = $this->token();

        $this->getObject('acme.foo.NAME', $token)->assertOk()->assertJson([
            'address' => 'acme.foo.NAME',
            'environment' => 'dev',
            'scope' => 'project',
            'content' => 'project-value',
            'version' => 1,
        ]);

        // No environment given: the default environment (dev) applies.
        $this->getObject('acme.foo.ADMIN_USER', $token)->assertJson(['content' => 'dev-admin', 'scope' => 'environment']);
        $this->getObject('acme.foo.prod.ADMIN_USER', $token)->assertJson(['content' => 'project-admin', 'environment' => 'prod']);
        $this->getObject('acme.foo.ADMIN_USER?env=prod', $token)->assertJson(['content' => 'project-admin']);
    }

    public function test_specific_versions_and_missing_versions(): void
    {
        $object = $this->object('NAME', 'one');
        $object->addVersion('two');
        $token = $this->token();

        $this->getObject('acme.foo.NAME', $token)->assertJson(['content' => 'two', 'version' => 2]);
        $this->getObject('acme.foo.NAME?version=1', $token)->assertJson(['content' => 'one', 'version' => 1]);
        $this->assertError($this->getObject('acme.foo.NAME?version=3', $token), 404, 'version_not_found');
        $this->assertError($this->getObject('acme.foo.NAME?version=abc', $token), 422, 'invalid_version');
    }

    public function test_sensitive_and_binary_content(): void
    {
        $this->object('PASSWORD', 'admin123', type: ObjectType::Secret);
        $bytes = random_bytes(64);
        ConfigObject::factory()->for($this->project)->type(ObjectType::Binary)->create(['name' => 'CERT'])->addVersion($bytes, filename: 'cert.p12');
        $token = $this->token();

        $this->getObject('acme.foo.PASSWORD', $token)->assertJson(['content' => 'admin123', 'type' => 'secret', 'encoding' => 'utf-8']);

        $response = $this->getObject('acme.foo.CERT', $token)->assertJson(['encoding' => 'base64', 'filename' => 'cert.p12']);
        $this->assertSame($bytes, base64_decode($response->json('content')));
    }

    public function test_invalid_objects_are_not_delivered(): void
    {
        ConfigObject::factory()->for($this->project)->type(ObjectType::Secret)->create(['name' => 'OLD', 'valid_until' => now()->subMinute()])->addVersion('x');
        ConfigObject::factory()->for($this->project)->type(ObjectType::Secret)->create(['name' => 'NEW', 'valid_from' => now()->addHour()])->addVersion('x');
        $token = $this->token();

        $this->assertError($this->getObject('acme.foo.OLD', $token), 409, 'object_expired');
        $this->assertError($this->getObject('acme.foo.NEW', $token), 409, 'object_not_yet_valid');
    }

    public function test_address_and_lookup_errors(): void
    {
        $this->object('NAME', 'value');
        $token = $this->token();

        $this->assertError($this->getObject('acme.foo', $token), 422, 'invalid_address');
        $this->assertError($this->getObject('acme.foo.dev.x.NAME', $token), 422, 'invalid_address');
        // Addresses without the organization prefix are no longer accepted.
        $this->assertError($this->getObject('foo.NAME', $token), 422, 'invalid_address');
        $this->assertError($this->getObject('acme.foo.dev.NAME?env=prod', $token), 422, 'environment_mismatch');
        $this->assertError($this->getObject('acme.foo.qa.NAME', $token), 404, 'environment_not_found');
        $this->assertError($this->getObject('acme.foo.MISSING', $token), 404, 'object_not_found');
    }

    public function test_tokens_are_bound_to_their_project_and_environment(): void
    {
        $other = Project::factory()->create(['slug' => 'bar']);
        ConfigObject::factory()->for($other)->withContent('foreign')->create(['name' => 'NAME']);
        $this->object('ADMIN_USER', 'project-admin');
        $this->object('ADMIN_USER', 'dev-admin', $this->dev);
        $devToken = $this->token(environment: $this->dev);

        $this->assertError($this->getObject('acme.bar.NAME', $devToken), 403, 'forbidden');
        $this->assertError($this->getObject('acme.nope.NAME', $devToken), 403, 'forbidden');
        $this->assertError($this->getObject('other.foo.NAME', $devToken), 403, 'forbidden');
        $this->assertError($this->withToken($devToken)->getJson('/api/v1/projects/foo/values'), 403, 'forbidden');
        $this->assertError($this->getObject('acme.foo.prod.ADMIN_USER', $devToken), 403, 'forbidden');
        $this->getObject('acme.foo.ADMIN_USER', $devToken)->assertJson(['content' => 'dev-admin']);
    }

    public function test_project_slugs_are_unique_per_organization_only(): void
    {
        $other = Project::factory()->for(Organization::factory()->create(['slug' => 'other']))->create(['slug' => 'foo']);
        ConfigObject::factory()->for($other)->withContent('other-value')->create(['name' => 'NAME']);
        $this->object('NAME', 'acme-value');
        [, $otherToken] = ApiToken::issue(['name' => 'ci', 'project_id' => $other->id]);

        $this->getObject('acme.foo.NAME', $this->token())->assertJson(['address' => 'acme.foo.NAME', 'content' => 'acme-value']);
        $this->getObject('other.foo.NAME', $otherToken)->assertJson(['address' => 'other.foo.NAME', 'content' => 'other-value']);
        $this->assertError($this->getObject('acme.foo.NAME', $otherToken), 403, 'forbidden');
    }

    public function test_token_states(): void
    {
        $this->object('NAME', 'value');

        $this->assertError($this->getJson('/api/v1/objects/acme.foo.NAME'), 401, 'unauthenticated');
        $this->assertError($this->getObject('acme.foo.NAME', 'cmp-not-a-real-token'), 401, 'invalid_token');

        [$expired, $expiredPlain] = ApiToken::issue(['name' => 'old', 'project_id' => $this->project->id, 'expires_at' => now()->subMinute()]);
        $this->assertError($this->getObject('acme.foo.NAME', $expiredPlain), 401, 'token_expired');

        [$revoked, $revokedPlain] = ApiToken::issue(['name' => 'gone', 'project_id' => $this->project->id]);
        $revoked->revoke();
        $this->assertError($this->getObject('acme.foo.NAME', $revokedPlain), 401, 'token_revoked');
    }

    public function test_user_tokens_follow_the_owners_rights(): void
    {
        $this->object('NAME', 'value');
        $owner = User::factory()->create();
        $this->project->members()->attach($owner, ['role' => ProjectRole::Admin]);
        [, $plain] = ApiToken::issue(['name' => 'mine', 'project_id' => $this->project->id, 'user_id' => $owner->id]);

        $this->assertStringStartsWith('cmu-', $plain);
        $this->getObject('acme.foo.NAME', $plain)->assertOk();

        $this->project->members()->updateExistingPivot($owner->id, ['role' => ProjectRole::Reader]);
        $this->assertError($this->getObject('acme.foo.NAME', $plain), 403, 'forbidden');

        $this->project->members()->updateExistingPivot($owner->id, ['role' => ProjectRole::Admin]);
        $owner->update(['is_active' => false]);
        $this->assertError($this->getObject('acme.foo.NAME', $plain), 403, 'forbidden');
    }

    public function test_values_merges_secrets_and_parameters_for_parsing(): void
    {
        $this->object('ADMIN_PASS', 'project-pass', type: ObjectType::Secret);
        $this->object('ADMIN_PASS', 'dev-pass', $this->dev, ObjectType::Secret);
        $this->object('URL', 'https://example.test');
        $this->object('envfile', 'A=##URL##', type: ObjectType::ConfigFile);
        ConfigObject::factory()->for($this->project)->type(ObjectType::Secret)->create(['name' => 'OLD', 'valid_until' => now()->subDay()])->addVersion('x');
        $token = $this->token();

        $this->withToken($token)->getJson('/api/v1/projects/acme.foo/values?env=dev')
            ->assertOk()
            ->assertExactJson([
                'organization' => 'acme',
                'organization' => 'acme',
                'project' => 'foo',
                'environment' => 'dev',
                'values' => ['ADMIN_PASS' => 'dev-pass', 'URL' => 'https://example.test'],
                'skipped' => [['name' => 'OLD', 'reason' => 'object_expired']],
            ]);
    }

    public function test_lists_return_their_content_and_parsed_values(): void
    {
        $this->object('DB', "HOST=db.local\nPASSWORD='p a ss'\n", type: ObjectType::SecretList);
        $this->object('EMPTY', 'X=1', type: ObjectType::Parameter);
        $token = $this->token();

        $this->getObject('acme.foo.DB', $token)->assertOk()->assertExactJson([
            'address' => 'acme.foo.DB',
            'organization' => 'acme',
            'project' => 'foo',
            'environment' => 'dev',
            'scope' => 'project',
            'name' => 'DB',
            'type' => 'secret_list',
            'version' => 1,
            'current_version' => 1,
            'encoding' => 'utf-8',
            'content' => "HOST=db.local\nPASSWORD='p a ss'\n",
            'filename' => null,
            'valid_from' => null,
            'valid_until' => null,
            'values' => ['HOST' => 'db.local', 'PASSWORD' => 'p a ss'],
        ]);

        $this->getObject('acme.foo.EMPTY', $token)->assertOk()->assertJsonMissingPath('values');
    }

    public function test_values_expand_list_entries_with_the_list_name_as_prefix(): void
    {
        $this->object('DB', "HOST=project-host\nUSER=app\nNAME=shop", type: ObjectType::ParameterList);
        $this->object('DB', "HOST=dev-host\nPASSWORD=dev-pass", $this->dev, ObjectType::SecretList);
        $this->object('DB_PASSWORD', 'single-wins', $this->dev, ObjectType::Secret);
        $this->object('CACHE', 'HOST=project-cache', type: ObjectType::ParameterList);
        $this->object('CACHE_HOST', 'project-single');
        $this->object('MAIL_HOST', 'project-single');
        $this->object('MAIL', 'HOST=dev-list', $this->dev, ObjectType::ParameterList);
        ConfigObject::factory()->for($this->project)->type(ObjectType::SecretList)->create(['name' => 'OLD', 'valid_until' => now()->subDay()])->addVersion('A=1');
        $token = $this->token();

        // The dev list replaces the project-wide list of the same name entirely.
        $this->withToken($token)->getJson('/api/v1/projects/acme.foo/values?env=dev')
            ->assertOk()
            ->assertExactJson([
                'organization' => 'acme',
                'organization' => 'acme',
                'project' => 'foo',
                'environment' => 'dev',
                'values' => [
                    'DB_HOST' => 'dev-host',
                    'DB_PASSWORD' => 'single-wins',
                    'CACHE_HOST' => 'project-single',
                    'MAIL_HOST' => 'dev-list',
                ],
                'skipped' => [['name' => 'OLD', 'reason' => 'object_expired']],
            ]);

        $prod = $this->withToken($token)->getJson('/api/v1/projects/acme.foo/values?env=prod')->assertOk();

        $this->assertEquals([
            'DB_HOST' => 'project-host',
            'DB_USER' => 'app',
            'DB_NAME' => 'shop',
            'CACHE_HOST' => 'project-single',
            'MAIL_HOST' => 'project-single',
        ], $prod->json('values'));
    }

    public function test_token_info_and_versions_endpoint(): void
    {
        $object = $this->object('NAME', 'one');
        $object->addVersion('two');
        $token = $this->token();

        $this->withToken($token)->getJson('/api/v1/token')
            ->assertOk()
            ->assertJson(['name' => 'ci', 'type' => 'project', 'organization' => 'acme', 'project' => 'foo', 'environment' => null, 'default_environment' => 'dev']);

        $this->withToken($token)->getJson('/api/v1/objects/acme.foo.NAME/versions')
            ->assertOk()
            ->assertJsonPath('current_version', 2)
            ->assertJsonCount(2, 'versions')
            ->assertJsonMissingPath('versions.0.content');
    }

    public function test_delivered_versions_record_last_access(): void
    {
        $object = $this->object('NAME', 'one');
        $object->addVersion('two');
        $unread = $this->object('OTHER', 'x', $this->prod);
        $token = $this->token();

        $this->freezeSecond();
        $this->getObject('acme.foo.NAME?version=1', $token)->assertOk();

        $versions = $object->versions()->orderBy('version')->get();
        $this->assertEquals(now(), $versions[0]->last_accessed_at);
        $this->assertNull($versions[1]->last_accessed_at);

        $this->withToken($token)->getJson('/api/v1/projects/acme.foo/values')->assertOk();
        $this->assertEquals(now(), $versions[1]->refresh()->last_accessed_at);
        $this->assertNull($unread->latestVersion()->first()->last_accessed_at);

        $this->withToken($token)->getJson('/api/v1/objects/acme.foo.NAME/versions')
            ->assertJsonPath('versions.0.last_accessed_at', now()->toIso8601String());
    }

    public function test_requests_are_logged_without_content(): void
    {
        $object = $this->object('PASSWORD', 'top-secret-value', type: ObjectType::Secret);
        $token = $this->token();

        $this->getObject('acme.foo.PASSWORD', $token)->assertOk();
        $this->getObject('acme.foo.MISSING', $token);

        $logs = ApiAccessLog::orderBy('id')->get();

        $this->assertSame([200, 404], $logs->pluck('status')->all());
        $this->assertSame($object->id, $logs[0]->config_object_id);
        $this->assertSame(1, $logs[0]->version);
        $this->assertSame('object_not_found', $logs[1]->error);
        $this->getObject('other.NAME', $token);
        $this->assertSame($this->project->id, ApiAccessLog::latest('id')->first()->project_id);

        $this->assertStringNotContainsString('top-secret-value', $logs->toJson());
        $this->assertStringNotContainsString($token, $logs->toJson());
    }

    public function test_only_reading_is_possible(): void
    {
        $this->object('NAME', 'value');

        $this->withToken($this->token())->putJson('/api/v1/objects/acme.foo.NAME', ['content' => 'x'])->assertStatus(405);
        $this->withToken($this->token())->deleteJson('/api/v1/objects/acme.foo.NAME')->assertStatus(405);
    }

    private function object(string $name, string $content, ?Environment $environment = null, ObjectType $type = ObjectType::Parameter): ConfigObject
    {
        $factory = ConfigObject::factory()->for($this->project)->type($type);

        if ($environment) {
            $factory = $factory->forEnvironment($environment);
        }

        return $factory->withContent($content)->create(['name' => $name]);
    }

    private function token(?Environment $environment = null): string
    {
        [, $plain] = ApiToken::issue(['name' => 'ci', 'project_id' => $this->project->id, 'environment_id' => $environment?->id]);

        return $plain;
    }

    private function getObject(string $pathAndQuery, string $token): TestResponse
    {
        return $this->withToken($token)->getJson('/api/v1/objects/'.$pathAndQuery);
    }

    private function assertError(TestResponse $response, int $status, string $code): void
    {
        $response->assertStatus($status)->assertJsonPath('error.code', $code);
    }
}
