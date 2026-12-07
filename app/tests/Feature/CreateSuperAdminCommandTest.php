<?php

namespace Tests\Feature;

use App\Enums\SecurityEventType;
use App\Enums\UserRole;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_super_admin(): void
    {
        $this->artisan('confsafe:create-super-admin', ['--name' => 'Ada', '--email' => 'ada@example.test'])
            ->expectsQuestion('Password (min. 16 characters)', 'correct-horse-battery')
            ->expectsQuestion('Confirm password', 'correct-horse-battery')
            ->assertSuccessful();

        $user = User::sole();

        $this->assertSame(UserRole::SuperAdmin, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('correct-horse-battery', $user->password));
        $this->assertDatabaseHas(SecurityEvent::class, [
            'type' => SecurityEventType::UserCreated,
            'subject_user_id' => $user->id,
        ]);
    }

    public function test_it_rejects_passwords_shorter_than_16_characters(): void
    {
        $this->artisan('confsafe:create-super-admin', ['--name' => 'Ada', '--email' => 'ada@example.test'])
            ->expectsQuestion('Password (min. 16 characters)', 'too-short-pass')
            ->expectsQuestion('Confirm password', 'too-short-pass')
            ->assertFailed();

        $this->assertDatabaseCount(User::class, 0);
    }

    public function test_it_rejects_an_existing_email(): void
    {
        User::factory()->create(['email' => 'ada@example.test']);

        $this->artisan('confsafe:create-super-admin', ['--name' => 'Ada', '--email' => 'ada@example.test'])
            ->expectsQuestion('Password (min. 16 characters)', 'correct-horse-battery')
            ->expectsQuestion('Confirm password', 'correct-horse-battery')
            ->assertFailed();

        $this->assertDatabaseCount(User::class, 1);
    }
}
