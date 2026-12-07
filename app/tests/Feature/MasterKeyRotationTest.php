<?php

namespace Tests\Feature;

use App\Enums\ObjectType;
use App\Models\ConfigObject;
use App\Models\ObjectVersion;
use App\Models\SecretShare;
use App\Security\MasterKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterKeyRotationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rotation_keeps_content_readable_throughout(): void
    {
        $oldKey = config('confsafe.master_key');
        $newKey = MasterKey::generate();

        $secret = ConfigObject::factory()->type(ObjectType::Secret)->withContent('rotate-me')->create();
        $parameter = ConfigObject::factory()->withContent('plain-value')->create();
        [$share, $token] = SecretShare::issue($secret->latestVersion, 24, null);
        $encryptedBefore = ObjectVersion::where('config_object_id', $secret->id)->value('content');

        // Step 1: new key active, old key still accepted for reading.
        $this->useKeys($newKey, $oldKey);
        $this->assertSame('rotate-me', $this->freshVersion($secret)->plaintext());

        // Step 2: re-encrypt everything with the new key.
        $this->artisan('confsafe:reencrypt', ['--force' => true])->assertSuccessful();
        $this->assertNotSame($encryptedBefore, ObjectVersion::where('config_object_id', $secret->id)->value('content'));
        $this->assertSame('plain-value', $this->freshVersion($parameter)->plaintext());

        // Step 3: old key removed, content still readable.
        $this->useKeys($newKey, null);
        $this->assertSame('rotate-me', $this->freshVersion($secret)->plaintext());
        $this->post("/share/{$token}")->assertOk()->assertSee('rotate-me');
    }

    public function test_reencrypt_fails_loudly_when_a_key_is_missing(): void
    {
        $secret = ConfigObject::factory()->type(ObjectType::Secret)->withContent('lost')->create();

        // A new key without the old one as previous key cannot decrypt existing content.
        $this->useKeys(MasterKey::generate(), null);

        $this->artisan('confsafe:reencrypt', ['--force' => true])->assertFailed();
        $this->assertNotNull(ObjectVersion::where('config_object_id', $secret->id)->value('content'));
    }

    public function test_invalid_previous_keys_are_rejected(): void
    {
        $this->expectExceptionMessage('CONFSAFE_PREVIOUS_MASTER_KEYS');

        MasterKey::fromConfig(MasterKey::generate(), null, 'base64:tooshort');
    }

    private function useKeys(string $current, ?string $previous): void
    {
        config(['confsafe.master_key' => $current, 'confsafe.previous_master_keys' => $previous]);
        $this->app->forgetInstance(MasterKey::class);
    }

    private function freshVersion(ConfigObject $object): ObjectVersion
    {
        return ObjectVersion::with('configObject')->where('config_object_id', $object->id)->latest('version')->first();
    }
}
