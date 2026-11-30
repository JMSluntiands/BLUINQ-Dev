<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\KillSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KillSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        KillSwitch::disable();
    }

    protected function tearDown(): void
    {
        KillSwitch::disable();
        parent::tearDown();
    }

    public function test_super_admin_can_view_and_toggle_kill_switch(): void
    {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->get(route('settings.kill-switch.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/KillSwitch/Index')
                ->where('active', false));

        $this->actingAs($superAdmin)
            ->post(route('settings.kill-switch.enable'))
            ->assertRedirect(route('settings.kill-switch.index'));

        $this->assertTrue(KillSwitch::active());

        $this->actingAs($superAdmin)
            ->get(route('settings.kill-switch.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('active', true));

        $this->actingAs($superAdmin)
            ->post(route('settings.kill-switch.disable'))
            ->assertRedirect(route('settings.kill-switch.index'));

        $this->assertFalse(KillSwitch::active());
    }

    public function test_regular_admin_cannot_open_kill_switch_page(): void
    {
        $admin = $this->adminUser([
            'email' => 'regular.admin@example.com',
        ]);

        $this->actingAs($admin)
            ->get(route('settings.kill-switch.index'))
            ->assertForbidden();
    }

    public function test_member_cannot_open_kill_switch_page(): void
    {
        $member = $this->memberUser();

        $this->actingAs($member)
            ->get(route('settings.kill-switch.index'))
            ->assertForbidden();
    }

    public function test_kill_switch_flags_add_job_block_for_non_super_admin(): void
    {
        $superAdmin = $this->superAdminUser();
        $admin = $this->adminUser([
            'email' => 'locked.admin@example.com',
        ]);
        $member = $this->memberUser();

        KillSwitch::enable($superAdmin->id);

        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('kill_switch_active', true)
                ->where('kill_switch_blocks_add_job', true));

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('kill_switch_active', true)
                ->where('kill_switch_blocks_add_job', true));

        $this->actingAs($superAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('kill_switch_active', true)
                ->where('kill_switch_blocks_add_job', false));
    }

    public function test_kill_switch_blocks_add_job_but_allows_other_writes(): void
    {
        $superAdmin = $this->superAdminUser();
        $admin = $this->adminUser([
            'email' => 'add.job.admin@example.com',
        ]);

        KillSwitch::enable($superAdmin->id);

        $job = \App\Models\DraftingRequest::query()->create([
            'user_id' => $admin->id,
            'status' => \App\Models\DraftingRequest::STATUS_NEW,
            'review_status' => \App\Models\DraftingRequest::REVIEW_ACCEPTED,
            'workflow_stage' => \App\Models\DraftingRequest::STAGE_MASTERLIST,
            'requested_at' => now(),
            'your_name' => 'Locked Add',
            'company_name' => 'Lock Co',
            'email' => 'locked-add@example.com',
            'site_address' => '1 Lock St',
            'site_owner_name' => 'Owner',
            'ceiling_heights' => '2700',
            'ndis_sda' => false,
        ]);

        $this->actingAs($admin)
            ->from(route('job.list'))
            ->post(route('job.board.add', $job))
            ->assertSessionHasErrors([
                'kill_switch' => 'Please contact admin to activate.',
            ]);

        $this->actingAs($admin)
            ->from(route('job.masterlist'))
            ->get(route('job.masterlist.create'))
            ->assertRedirect(route('job.masterlist'))
            ->assertSessionHasErrors([
                'kill_switch' => 'Please contact admin to activate.',
            ]);

        $this->actingAs($admin)
            ->from(route('dashboard'))
            ->post(route('logout'))
            ->assertRedirect();
    }

    public function test_users_can_still_login_while_kill_switch_is_on(): void
    {
        $member = $this->memberUser([
            'email' => 'member.lock@example.com',
            'password' => 'password',
        ]);

        KillSwitch::enable();

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $member->email,
                'password' => 'password',
            ])
            ->assertRedirect();

        $this->assertAuthenticatedAs($member);
    }

    public function test_super_admin_login_lands_on_kill_switch(): void
    {
        $superAdmin = $this->superAdminUser([
            'password' => 'password',
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $superAdmin->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('settings.kill-switch.index'));
    }

    public function test_super_admin_can_download_database_dump(): void
    {
        $superAdmin = $this->superAdminUser();
        $path = storage_path('app/tmp/test-kill-switch-dump.sql');
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, "-- test dump\n");

        $this->mock(\App\Support\DatabaseDumper::class, function ($mock) use ($path) {
            $mock->shouldReceive('dumpToFile')
                ->once()
                ->andReturn($path);
        });

        $this->actingAs($superAdmin)
            ->get(route('settings.kill-switch.download-db'))
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_regular_admin_cannot_download_database_dump(): void
    {
        $admin = $this->adminUser([
            'email' => 'regular.admin.download@example.com',
        ]);

        $this->actingAs($admin)
            ->get(route('settings.kill-switch.download-db'))
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function adminUser(array $overrides = []): User
    {
        $adminRoleId = Role::query()->where('slug', 'admin')->value('id');

        return User::factory()->create(array_merge([
            'role_id' => $adminRoleId,
            'email' => 'admin.'.uniqid('', true).'@example.com',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function superAdminUser(array $overrides = []): User
    {
        $emails = config('bluinq.super_admin_emails', []);
        $email = $emails[0] ?? 'superadmin@bluinq.local';

        return $this->adminUser(array_merge([
            'email' => $email,
            'name' => 'Super Admin',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function memberUser(array $overrides = []): User
    {
        $memberRoleId = Role::query()->where('slug', 'user')->value('id');

        return User::factory()->create(array_merge([
            'role_id' => $memberRoleId,
        ], $overrides));
    }
}
