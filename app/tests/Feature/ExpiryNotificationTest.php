<?php

namespace Tests\Feature;

use App\Enums\ObjectType;
use App\Enums\ProjectRole;
use App\Models\ConfigObject;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Notifications\ObjectExpiring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ExpiryNotificationTest extends TestCase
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
            ->create();
    }

    public function test_project_admins_are_notified_once_per_threshold(): void
    {
        Notification::fake();
        $object = $this->secret(now()->addDays(10));

        $this->artisan('confsafe:notify-expiring')->assertSuccessful();
        $this->artisan('confsafe:notify-expiring')->assertSuccessful();

        Notification::assertSentToTimes($this->admin, ObjectExpiring::class, 1);
        Notification::assertNotSentTo($this->reader, ObjectExpiring::class);
        $this->assertSame(14, $object->refresh()->expiry_notified_days);

        // One day before expiry the next notice is due, then the "expired" notice.
        $this->travel(9)->days();
        $this->artisan('confsafe:notify-expiring');
        $this->travel(2)->days();
        $this->artisan('confsafe:notify-expiring');
        $this->artisan('confsafe:notify-expiring');

        Notification::assertSentToTimes($this->admin, ObjectExpiring::class, 3);
        $this->assertSame(0, $object->refresh()->expiry_notified_days);
    }

    public function test_expiring_secret_lists_are_announced(): void
    {
        Notification::fake();
        ConfigObject::factory()->for($this->project)->type(ObjectType::SecretList)->withContent('A=1')->create(['valid_until' => now()->addDays(10)]);

        $this->artisan('confsafe:notify-expiring')->assertSuccessful();

        Notification::assertSentToTimes($this->admin, ObjectExpiring::class, 1);
    }

    public function test_extending_validity_starts_notices_over(): void
    {
        Notification::fake();
        $object = $this->secret(now()->addDays(5));

        $this->artisan('confsafe:notify-expiring');
        $object->update(['valid_until' => now()->addDays(6)]);
        $this->artisan('confsafe:notify-expiring');

        Notification::assertSentToTimes($this->admin, ObjectExpiring::class, 2);
    }

    public function test_far_future_parameters_and_old_expiries_are_ignored(): void
    {
        Notification::fake();
        $this->secret(now()->addDays(30));
        $this->secret(now()->subDays(30));
        ConfigObject::factory()->for($this->project)->withContent('x')->create(['valid_until' => now()->addDay()]);

        $this->artisan('confsafe:notify-expiring');

        Notification::assertNothingSent();
    }

    public function test_organization_owners_are_notified_when_the_project_has_no_admin(): void
    {
        Notification::fake();
        $owner = User::factory()->globalAdmin()->create();
        $otherOwner = User::factory()->globalAdmin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        Organization::factory()->withOwner($otherOwner)->create();
        $orphan = Project::factory()->for(Organization::factory()->withOwner($owner))->create();
        ConfigObject::factory()->for($orphan)->type(ObjectType::Key)->withContent('k')->create(['valid_until' => now()->addDay()]);

        $this->artisan('confsafe:notify-expiring');

        Notification::assertSentTo($owner, ObjectExpiring::class);
        Notification::assertNotSentTo([$otherOwner, $superAdmin], ObjectExpiring::class);
    }

    public function test_super_admins_are_notified_when_the_project_has_no_admin_and_no_owner(): void
    {
        Notification::fake();
        $superAdmin = User::factory()->superAdmin()->create();
        $orphan = Project::factory()->create();
        ConfigObject::factory()->for($orphan)->type(ObjectType::Key)->withContent('k')->create(['valid_until' => now()->addDay()]);

        $this->artisan('confsafe:notify-expiring');

        Notification::assertSentTo($superAdmin, ObjectExpiring::class);
    }

    public function test_notification_is_stored_for_the_bell_and_mailed_without_content(): void
    {
        $object = $this->secret(now()->addDay(), 'super-secret-value');

        $this->artisan('confsafe:notify-expiring');

        $notification = $this->admin->notifications()->sole();
        $this->assertStringContainsString($object->address(), json_encode($notification->data));
        $this->assertStringNotContainsString('super-secret-value', json_encode($notification->data));

        $mail = (new ObjectExpiring($object))->toMail($this->admin);
        $this->assertStringNotContainsString('super-secret-value', implode(' ', $mail->introLines));
    }

    private function secret(\DateTimeInterface $validUntil, string $content = 'value'): ConfigObject
    {
        return ConfigObject::factory()->for($this->project)->type(ObjectType::Secret)->withContent($content)->create(['valid_until' => $validUntil]);
    }
}
