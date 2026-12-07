<?php

namespace Tests\Feature;

use App\Enums\ObjectType;
use App\Enums\ProjectRole;
use App\Enums\SecurityEventType;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\ApiTokensRelationManager;
use App\Jobs\QueueHeartbeat;
use App\Models\ApiToken;
use App\Models\ConfigObject;
use App\Models\Project;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\ObjectExpiring;
use App\Support\SystemSettings;
use App\Support\SystemStatus;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->superAdmin()->create();
    }

    public function test_only_super_admins_open_the_settings_page(): void
    {
        $this->actingAs($this->superAdmin)->get(Settings::getUrl())->assertOk()->assertSee(__('System status'));

        $this->actingAs(User::factory()->globalAdmin()->create())->get(Settings::getUrl())->assertForbidden();
        $this->actingAs(User::factory()->create())->get(Settings::getUrl())->assertForbidden();
    }

    public function test_defaults_come_from_the_config(): void
    {
        $settings = app(SystemSettings::class);

        $this->assertSame([14, 1, 0], $settings->expiryNoticeDays());
        $this->assertSame(365, $settings->tokenDefaultDays());
        $this->assertNull($settings->tokenMaxDays());
        $this->assertSame(config('confsafe.tokens.rate_limit'), $settings->apiRateLimit());
        $this->assertSame(5120, $settings->maxFileKilobytes());
        $this->assertSame(config('confsafe.share_link_hours'), $settings->shareLinkHours());
    }

    public function test_super_admin_saves_settings_and_the_change_is_logged(): void
    {
        $this->actingAs($this->superAdmin);

        Livewire::test(Settings::class)
            ->assertFormSet(['api_rate_limit' => config('confsafe.tokens.rate_limit'), 'share_link_max_hours' => 168])
            ->fillForm([
                'expiry_notice_days' => ['30', '7', '0', '7'],
                'token_default_days' => 30,
                'token_max_days' => 90,
                'api_rate_limit' => 60,
                'max_file_kilobytes' => 2048,
                'share_link_max_hours' => 24,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('Settings saved'));

        $settings = app(SystemSettings::class);

        $this->assertSame([30, 7, 0], $settings->expiryNoticeDays());
        $this->assertSame(30, $settings->tokenDefaultDays());
        $this->assertSame(90, $settings->tokenMaxDays());
        $this->assertSame(60, $settings->apiRateLimit());
        $this->assertSame(2048, $settings->maxFileKilobytes());
        $this->assertSame([1, 4, 24], $settings->shareLinkHours());

        $event = SecurityEvent::where('type', SecurityEventType::SettingsUpdated)->sole();
        $this->assertSame($this->superAdmin->id, $event->user_id);
        $this->assertEqualsCanonicalizing(
            ['expiry_notice_days', 'token_default_days', 'token_max_days', 'api_rate_limit', 'max_file_kilobytes', 'share_link_max_hours'],
            $event->context['changed'],
        );
    }

    public function test_invalid_settings_are_rejected(): void
    {
        $this->actingAs($this->superAdmin);

        Livewire::test(Settings::class)
            ->fillForm([
                'expiry_notice_days' => ['abc'],
                'token_default_days' => 100,
                'token_max_days' => 30,
                'api_rate_limit' => 1,
                'max_file_kilobytes' => SystemSettings::MAX_FILE_KILOBYTES_LIMIT + 1,
            ])
            ->call('save')
            ->assertHasFormErrors(['expiry_notice_days.0', 'token_default_days', 'api_rate_limit', 'max_file_kilobytes']);

        $this->assertDatabaseEmpty('settings');
    }

    public function test_status_reports_heartbeats(): void
    {
        $status = fn (): array => collect(app(SystemStatus::class)->checks())->pluck('state', 'label')->all();

        $this->assertSame('danger', $status()[__('Scheduler')]);
        $this->assertSame('danger', $status()[__('Queue worker')]);
        $this->assertSame('ok', $status()[__('Master key')]);

        Cache::forever(SystemStatus::SCHEDULER_HEARTBEAT_KEY, now()->getTimestamp());
        QueueHeartbeat::dispatch();

        $this->assertSame('ok', $status()[__('Scheduler')]);
        $this->assertSame('ok', $status()[__('Queue worker')]);

        $this->travel(20)->minutes();

        $this->assertSame('danger', $status()[__('Scheduler')]);
        $this->assertSame('danger', $status()[__('Queue worker')]);
    }

    public function test_test_mail_is_sent_to_the_super_admin(): void
    {
        $this->actingAs($this->superAdmin);

        Livewire::test(Settings::class)
            ->callAction('sendTestMail')
            ->assertNotified(__('Test mail sent to :email.', ['email' => $this->superAdmin->email]));

        $messages = app('mailer')->getSymfonyTransport()->messages();

        $this->assertCount(1, $messages);
        $this->assertSame($this->superAdmin->email, $messages->first()->getEnvelope()->getRecipients()[0]->getAddress());
    }

    public function test_expiry_notice_days_are_used_and_can_switch_notices_off(): void
    {
        Notification::fake();
        $admin = User::factory()->create();
        $project = Project::factory()->withMember($admin, ProjectRole::Admin)->create();
        ConfigObject::factory()->for($project)->type(ObjectType::Secret)->withContent('x')->create(['valid_until' => now()->addDays(20)]);

        app(SystemSettings::class)->update(['expiry_notice_days' => []]);
        $this->artisan('confsafe:notify-expiring')->assertSuccessful();
        Notification::assertNothingSent();

        app(SystemSettings::class)->update(['expiry_notice_days' => [30]]);
        $this->artisan('confsafe:notify-expiring')->assertSuccessful();
        Notification::assertSentToTimes($admin, ObjectExpiring::class, 1);
    }

    public function test_maximum_token_lifetime_is_enforced(): void
    {
        $admin = User::factory()->create();
        $project = Project::factory()->withMember($admin, ProjectRole::Admin)->create();
        app(SystemSettings::class)->update(['token_default_days' => 7, 'token_max_days' => 30]);
        $this->actingAs($admin);

        $component = fn () => Livewire::test(ApiTokensRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);

        $component()
            ->callAction(TestAction::make('createToken')->table(), ['name' => 'forever', 'kind' => 'project', 'expires_at' => null])
            ->assertHasActionErrors(['expires_at' => 'required']);
        $component()
            ->callAction(TestAction::make('createToken')->table(), ['name' => 'long', 'kind' => 'project', 'expires_at' => now()->addDays(60)])
            ->assertHasActionErrors(['expires_at']);

        $this->assertSame(0, ApiToken::count());

        $component()
            ->callAction(TestAction::make('createToken')->table(), ['name' => 'ci', 'kind' => 'project'])
            ->assertHasNoActionErrors();

        $this->assertTrue(ApiToken::sole()->expires_at->isSameDay(now()->addDays(7)));
    }

    public function test_api_rate_limit_setting_applies(): void
    {
        $project = Project::factory()->create(['slug' => 'foo']);
        [, $token] = ApiToken::issue(['name' => 'ci', 'project_id' => $project->id]);
        app(SystemSettings::class)->update(['api_rate_limit' => 10]);

        for ($i = 0; $i < 10; $i++) {
            $this->withToken($token)->getJson('/api/v1/token')->assertOk();
        }

        $this->withToken($token)->getJson('/api/v1/token')->assertStatus(429);
    }
}
