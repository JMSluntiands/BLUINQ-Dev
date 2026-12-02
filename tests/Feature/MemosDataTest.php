<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\MemosData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MemosDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        MemosData::disable();
    }

    protected function tearDown(): void
    {
        MemosData::disable();
        parent::tearDown();
    }

    public function test_super_admin_can_view_and_toggle_memosdata(): void
    {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->get(route('settings.memosdata.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/MemosData/Index')
                ->where('active', false));

        $this->actingAs($superAdmin)
            ->post(route('settings.memosdata.enable'))
            ->assertRedirect(route('settings.memosdata.index'));

        $this->assertTrue(MemosData::active());

        $this->actingAs($superAdmin)
            ->get(route('settings.memosdata.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('active', true));

        $this->actingAs($superAdmin)
            ->post(route('settings.memosdata.disable'))
            ->assertRedirect(route('settings.memosdata.index'));

        $this->assertFalse(MemosData::active());
    }

    public function test_regular_admin_cannot_open_memosdata_page(): void
    {
        $admin = $this->adminUser([
            'email' => 'regular.admin@example.com',
        ]);

        $this->actingAs($admin)
            ->get(route('settings.memosdata.index'))
            ->assertForbidden();
    }

    public function test_member_cannot_open_memosdata_page(): void
    {
        $member = $this->memberUser();

        $this->actingAs($member)
            ->get(route('settings.memosdata.index'))
            ->assertForbidden();
    }

    public function test_memosdata_flags_add_job_block_for_non_super_admin(): void
    {
        $superAdmin = $this->superAdminUser();
        $admin = $this->adminUser([
            'email' => 'locked.admin@example.com',
        ]);
        $member = $this->memberUser();

        MemosData::enable($superAdmin->id);

        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('memosdata_active', true)
                ->where('memosdata_blocks_add_job', true));

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('memosdata_active', true)
                ->where('memosdata_blocks_add_job', true));

        $this->actingAs($superAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('memosdata_active', true)
                ->where('memosdata_blocks_add_job', false));
    }

    public function test_memosdata_blocks_add_job_but_allows_other_writes(): void
    {
        $superAdmin = $this->superAdminUser();
        $admin = $this->adminUser([
            'email' => 'add.job.admin@example.com',
        ]);

        MemosData::enable($superAdmin->id);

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
                'memosdata' => 'Please contact admin to activate.',
            ]);

        $this->actingAs($admin)
            ->from(route('job.masterlist'))
            ->get(route('job.masterlist.create'))
            ->assertRedirect(route('job.masterlist'))
            ->assertSessionHasErrors([
                'memosdata' => 'Please contact admin to activate.',
            ]);

        $this->actingAs($admin)
            ->from(route('dashboard'))
            ->post(route('logout'))
            ->assertRedirect();
    }

    public function test_users_can_still_login_while_memosdata_is_on(): void
    {
        $member = $this->memberUser([
            'email' => 'member.lock@example.com',
            'password' => 'password',
        ]);

        MemosData::enable();

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $member->email,
                'password' => 'password',
            ])
            ->assertRedirect();

        $this->assertAuthenticatedAs($member);
    }

    public function test_super_admin_login_lands_on_memosdata(): void
    {
        $superAdmin = $this->superAdminUser([
            'password' => 'password',
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $superAdmin->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('settings.memosdata.index'));
    }

    public function test_super_admin_can_download_database_dump(): void
    {
        $superAdmin = $this->superAdminUser();
        $path = storage_path('app/tmp/test-memosdata-dump.sql');
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, "-- test dump\n");

        $this->mock(\App\Support\DatabaseDumper::class, function ($mock) use ($path) {
            $mock->shouldReceive('dumpToFile')
                ->once()
                ->andReturn($path);
        });

        $this->actingAs($superAdmin)
            ->get(route('settings.memosdata.download-db'))
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_remote_endpoint_rejects_missing_or_wrong_token(): void
    {
        config(['bluinq.memosdata_secret' => '']);

        $this->postJson('/api/memosdata', ['active' => true])
            ->assertNotFound();
        $this->assertFalse(MemosData::active());

        config(['bluinq.memosdata_secret' => 'test-secret']);

        $this->postJson('/api/memosdata', ['active' => true])
            ->assertUnauthorized();

        $this->postJson('/api/memosdata', ['active' => true], [
            'X-Bluinq-Memosdata-Token' => 'wrong-secret',
        ])->assertUnauthorized();

        $this->assertFalse(MemosData::active());
    }

    public function test_remote_endpoint_toggles_local_memosdata(): void
    {
        config(['bluinq.memosdata_secret' => 'test-secret']);

        $this->postJson('/api/memosdata', ['active' => true], [
            'X-Bluinq-Memosdata-Token' => 'test-secret',
        ])
            ->assertOk()
            ->assertJson(['active' => true]);

        $this->assertTrue(MemosData::active());

        $this->postJson('/api/memosdata', ['active' => false], [
            'X-Bluinq-Memosdata-Token' => 'test-secret',
        ])
            ->assertOk()
            ->assertJson(['active' => false]);

        $this->assertFalse(MemosData::active());
    }

    public function test_enabling_memosdata_also_locks_the_configured_site(): void
    {
        config([
            'bluinq.memosdata_secret' => 'test-secret',
            'bluinq.memosdata_remote_url' => 'https://other.test/api/memosdata',
        ]);

        Http::fake([
            'https://other.test/api/memosdata' => Http::response(['active' => true], 200),
        ]);

        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->post(route('settings.memosdata.sites.update', 'other.test'), [
                'active' => true,
            ])
            ->assertRedirect(route('settings.memosdata.index'))
            ->assertSessionHas('status', 'other.test is locked.');

        $this->assertFalse(MemosData::active());

        Http::assertSent(function ($request) {
            return $request->url() === 'https://other.test/api/memosdata'
                && $request->method() === 'POST'
                && $request['active'] === true
                && $request->hasHeader('X-Bluinq-Memosdata-Token', 'test-secret');
        });
    }

    public function test_remote_failure_is_reported_and_this_site_still_locks(): void
    {
        config([
            'bluinq.memosdata_secret' => 'test-secret',
            'bluinq.memosdata_remote_url' => 'https://other.test/api/memosdata',
        ]);

        Http::fake([
            'https://other.test/api/memosdata' => Http::response(['message' => 'no'], 401),
        ]);

        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->post(route('settings.memosdata.sites.update', 'other.test'), [
                'active' => true,
            ])
            ->assertRedirect(route('settings.memosdata.index'))
            ->assertSessionHasErrors('remote_memosdata');

        $this->assertFalse(MemosData::active());
    }

    public function test_bluinq_button_locks_matrix_dev_and_prod_together(): void
    {
        config([
            'app.url' => 'https://killswitch.luntian.com.au',
            'bluinq.memosdata_secret' => 'test-secret',
            'bluinq.memosdata_remote_url' => 'https://matrix.bluinq.net, https://dev.bluinq.net, https://prod.bluinq.net',
        ]);

        Http::fake([
            'https://matrix.bluinq.net/api/memosdata' => Http::response(['active' => true], 200),
            'https://dev.bluinq.net/api/memosdata' => Http::response(['active' => true], 200),
            'https://prod.bluinq.net/api/memosdata' => Http::response(['active' => true], 200),
        ]);

        $this->actingAs($this->superAdminUser())
            ->post(route('settings.memosdata.update'), [
                'active' => true,
            ])
            ->assertRedirect(route('settings.memosdata.index'))
            ->assertSessionHas('status', 'Bluinq.net is locked.');

        $this->assertFalse(MemosData::active());

        foreach ([
            'https://matrix.bluinq.net/api/memosdata',
            'https://dev.bluinq.net/api/memosdata',
            'https://prod.bluinq.net/api/memosdata',
        ] as $url) {
            Http::assertSent(function ($request) use ($url) {
                return $request->method() === 'POST'
                    && $request->url() === $url
                    && $request['active'] === true;
            });
        }
    }

    public function test_turning_on_dev_does_not_lock_matrix_or_prod(): void
    {
        config([
            'app.url' => 'https://killswitch.luntian.com.au',
            'bluinq.memosdata_secret' => 'test-secret',
            'bluinq.memosdata_remote_url' => 'https://matrix.bluinq.net, https://dev.bluinq.net, https://prod.bluinq.net',
        ]);

        Http::fake([
            'https://matrix.bluinq.net/api/memosdata' => Http::response(['active' => true], 200),
            'https://dev.bluinq.net/api/memosdata' => Http::response(['active' => true], 200),
            'https://prod.bluinq.net/api/memosdata' => Http::response(['active' => true], 200),
        ]);

        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->post(route('settings.memosdata.sites.update', 'dev.bluinq.net'), [
                'active' => true,
            ])
            ->assertRedirect(route('settings.memosdata.index'))
            ->assertSessionHas('status', 'dev.bluinq.net is locked.');

        $this->assertFalse(MemosData::active());

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://dev.bluinq.net/api/memosdata'
                && $request['active'] === true;
        });

        Http::assertNotSent(function ($request) {
            return $request->method() === 'POST'
                && in_array($request->url(), [
                    'https://matrix.bluinq.net/api/memosdata',
                    'https://prod.bluinq.net/api/memosdata',
                ], true);
        });
    }

    public function test_memosdata_page_lists_each_remote_site(): void
    {
        config([
            'bluinq.memosdata_secret' => 'test-secret',
            'bluinq.memosdata_remote_url' => 'https://matrix.bluinq.net,https://dev.bluinq.net,https://prod.bluinq.net',
        ]);

        Http::fake([
            'https://matrix.bluinq.net/api/memosdata' => Http::response(['active' => true], 200),
            'https://dev.bluinq.net/api/memosdata' => Http::response(['active' => false], 200),
            'https://prod.bluinq.net/api/memosdata' => Http::response(['message' => 'no'], 404),
        ]);

        $this->actingAs($this->superAdminUser())
            ->get(route('settings.memosdata.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/MemosData/Index')
                ->where('remotes.0.host', 'matrix.bluinq.net')
                ->where('remotes.0.active', true)
                ->where('remotes.0.linked', true)
                ->where('remotes.0.http_status', 200)
                ->where('remotes.1.host', 'dev.bluinq.net')
                ->where('remotes.1.active', false)
                ->where('remotes.1.linked', true)
                ->where('remotes.2.host', 'prod.bluinq.net')
                ->where('remotes.2.active', null)
                ->where('remotes.2.linked', false)
                ->where('remotes.2.http_status', 404));
    }

    public function test_remote_status_endpoint_reports_local_state(): void
    {
        config(['bluinq.memosdata_secret' => 'test-secret']);
        MemosData::enable();

        $this->getJson('/api/memosdata', [
            'X-Bluinq-Memosdata-Token' => 'test-secret',
        ])
            ->assertOk()
            ->assertJson(['active' => true]);

        $this->getJson('/api/memosdata')->assertUnauthorized();
    }

    public function test_remote_database_endpoint_requires_token_and_returns_dump(): void
    {
        config(['bluinq.memosdata_secret' => '']);

        $this->get('/api/memosdata/database')->assertNotFound();

        config(['bluinq.memosdata_secret' => 'test-secret']);

        $this->get('/api/memosdata/database')->assertUnauthorized();

        $path = storage_path('app/tmp/test-remote-dump.sql');
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, "-- remote dump\n");

        $this->mock(\App\Support\DatabaseDumper::class, function ($mock) use ($path) {
            $mock->shouldReceive('dumpToFile')->once()->andReturn($path);
        });

        $this->get('/api/memosdata/database', [
            'X-Bluinq-Memosdata-Token' => 'test-secret',
        ])
            ->assertOk()
            ->assertDownload();
    }

    public function test_super_admin_can_download_another_sites_database(): void
    {
        config([
            'app.url' => 'https://killswitch.luntian.com.au',
            'bluinq.memosdata_secret' => 'test-secret',
            'bluinq.memosdata_remote_url' => 'https://dev.bluinq.net',
        ]);

        Http::fake([
            'https://dev.bluinq.net/api/memosdata/database' => Http::response("-- remote dump\n", 200, [
                'Content-Disposition' => 'attachment; filename="dev-bluinq.sql"',
            ]),
        ]);

        $this->actingAs($this->superAdminUser())
            ->get(route('settings.memosdata.sites.download-db', 'dev.bluinq.net'))
            ->assertOk()
            ->assertDownload('dev-bluinq.sql');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://dev.bluinq.net/api/memosdata/database'
                && $request->method() === 'GET'
                && $request->hasHeader('X-Bluinq-Memosdata-Token', 'test-secret');
        });
    }

    public function test_unknown_site_database_download_is_rejected(): void
    {
        config([
            'bluinq.memosdata_secret' => 'test-secret',
            'bluinq.memosdata_remote_url' => 'https://dev.bluinq.net',
        ]);

        $this->actingAs($this->superAdminUser())
            ->get(route('settings.memosdata.sites.download-db', 'nope.test'))
            ->assertRedirect(route('settings.memosdata.index'))
            ->assertSessionHasErrors('database_download');
    }

    public function test_regular_admin_cannot_download_database_dump(): void
    {
        $admin = $this->adminUser([
            'email' => 'regular.admin.download@example.com',
        ]);

        $this->actingAs($admin)
            ->get(route('settings.memosdata.download-db'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('settings.memosdata.sites.download-db', 'dev.bluinq.net'))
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
