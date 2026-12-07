<?php

namespace Tests\Feature;

use App\Enums\SecurityEventType;
use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_list_users(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->get(UserResource::getUrl('index'))
            ->assertOk()
            ->assertSee($admin->email);
    }

    public function test_global_admins_and_users_cannot_manage_users(): void
    {
        foreach ([User::factory()->globalAdmin()->create(), User::factory()->create()] as $user) {
            $this->actingAs($user)
                ->get(UserResource::getUrl('index'))
                ->assertForbidden();
        }
    }

    public function test_super_admin_creates_a_user_and_the_event_is_logged(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Grace',
                'email' => 'grace@example.test',
                'role' => UserRole::GlobalAdmin,
                'is_active' => true,
                'password' => 'a-long-enough-password',
                'passwordConfirmation' => 'a-long-enough-password',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'grace@example.test')->sole();

        $this->assertSame(UserRole::GlobalAdmin, $user->role);
        $this->assertTrue(Hash::check('a-long-enough-password', $user->password));
        $this->assertDatabaseHas(SecurityEvent::class, [
            'type' => SecurityEventType::UserCreated,
            'user_id' => $admin->id,
            'subject_user_id' => $user->id,
        ]);
    }

    public function test_passwords_need_at_least_16_characters(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Grace',
                'email' => 'grace@example.test',
                'role' => UserRole::User,
                'password' => 'short-password',
                'passwordConfirmation' => 'short-password',
            ])
            ->call('create')
            ->assertHasFormErrors(['password']);
    }

    public function test_editing_without_password_keeps_the_current_one(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $user = User::factory()->create();
        $hash = $user->password;

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['name' => 'Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertSame('Renamed', $user->name);
        $this->assertSame($hash, $user->password);
    }

    public function test_super_admin_cannot_change_own_role_or_deactivate_themselves(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->assertFormFieldDisabled('role')
            ->assertFormFieldDisabled('is_active')
            ->fillForm(['role' => UserRole::User, 'is_active' => false])
            ->call('save');

        $admin->refresh();
        $this->assertSame(UserRole::SuperAdmin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertFalse($admin->can('delete', $admin));
    }

    public function test_role_changes_are_logged_without_password_values(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm([
                'role' => UserRole::GlobalAdmin,
                'password' => 'another-long-password',
                'passwordConfirmation' => 'another-long-password',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $event = SecurityEvent::where('type', SecurityEventType::UserUpdated)->sole();

        $this->assertSame($user->id, $event->subject_user_id);
        $this->assertSame('global_admin', $event->context['role']);
        $this->assertContains('password', $event->context['changed']);
        $this->assertStringNotContainsString('another-long-password', json_encode($event->context));
    }
}
