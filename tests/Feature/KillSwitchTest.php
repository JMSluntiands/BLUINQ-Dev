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

    public function test_kill_switch_locks_non_super_admin_but_allows_browsing(): void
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
                ->where('kill_switch_locked', true));

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('kill_switch_locked', true));

        $this->actingAs($superAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('kill_switch_locked', false)
                ->where('kill_switch_active', true));
    }

    public function test_kill_switch_blocks_writes_for_locked_users(): void
    {
        $superAdmin = $this->superAdminUser();
        $member = $this->memberUser();

        KillSwitch::enable($superAdmin->id);

        $this->actingAs($member)
            ->from(route('dashboard'))
            ->post(route('logout'))
            ->assertRedirect();

        $this->actingAs($member)
            ->from(route('dashboard'))
            ->post('/settings/users', [
                'name' => 'Blocked',
                'email' => 'blocked@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role_id' => Role::query()->where('slug', 'user')->value('id'),
                'employment_status' => 'regular',
            ])
            ->assertSessionHasErrors([
                'kill_switch' => 'Please contact admin to activate.',
            ]);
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
