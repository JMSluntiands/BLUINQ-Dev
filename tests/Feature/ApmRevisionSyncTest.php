<?php

namespace Tests\Feature;

use App\Models\CrmCategory;
use App\Models\DraftingRequest;
use App\Models\DraftingRequestAccountEntry;
use App\Models\DraftingRequestAssignment;
use App\Models\DraftingRequestRevision;
use App\Models\Role;
use App\Models\SdaType;
use App\Models\ServiceEngaging;
use App\Models\StoreyLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApmRevisionSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_slim_revision_can_be_created_without_drafter(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);

        $code = $job->jobNumber().'-01';

        $response = $this->actingAs($user)->post(
            route('job.drafting.revisions.store', $job),
            [
                'code' => $code,
                'log_date' => now()->toDateString(),
                'category' => $category->code,
                'status' => DraftingRequest::STATUS_NEW,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHas('status', 'drf-revision-added');

        $revision = DraftingRequestRevision::query()
            ->where('drafting_request_id', $job->id)
            ->where('code', $code)
            ->first();

        $this->assertNotNull($revision);
        $this->assertNull($revision->drafter_user_id);
        $this->assertNull($revision->drafting_hours);
        $this->assertSame($category->code, $revision->category);
        $this->assertSame(DraftingRequest::STATUS_NEW, $revision->status);
    }

    public function test_board_assign_slot_zero_syncs_drafter_and_hours_to_latest_revision(): void
    {
        $user = $this->adminUser();
        $drafter = User::factory()->create([
            'role_id' => Role::query()->where('slug', 'admin')->value('id'),
        ]);
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_NEW,
        ]);

        $this->actingAs($user)->patch(
            route('job.drafting.assignments.update', $job),
            [
                'role' => DraftingRequestAssignment::ROLE_DRAFTING,
                'slot' => 0,
                'user_id' => $drafter->id,
                'hours' => 12.5,
            ],
        )->assertRedirect();

        $revision = DraftingRequestRevision::query()
            ->where('drafting_request_id', $job->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($revision);
        $this->assertSame($drafter->id, $revision->drafter_user_id);
        $this->assertSame('12.50', (string) $revision->drafting_hours);
        $this->assertNotNull($revision->drafter_initials);
    }

    public function test_changing_user_initials_updates_revision_snapshots_and_board_badges(): void
    {
        $admin = $this->adminUser();
        $drafter = User::factory()->create([
            'role_id' => Role::query()->where('slug', 'admin')->value('id'),
            'name' => 'Alex Drafter',
            'initials' => 'AD',
        ]);
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($admin, $storeyLevel, $category);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $admin->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_NEW,
            'drafter_user_id' => $drafter->id,
            'drafter_initials' => 'AD',
            'drafting_hours' => 2,
        ]);

        DraftingRequestAssignment::query()->create([
            'drafting_request_id' => $job->id,
            'role' => DraftingRequestAssignment::ROLE_DRAFTING,
            'slot' => 0,
            'user_id' => $drafter->id,
            'hours' => 2,
        ]);

        $drafter->forceFill(['initials' => 'AC'])->save();

        $revision = DraftingRequestRevision::query()
            ->where('drafting_request_id', $job->id)
            ->first();

        $this->assertSame('AC', $revision?->drafter_initials);
        $this->assertSame('AC', $revision?->resolvedDrafterInitials());

        $job->load([
            'assignments.user:id,name,initials',
            'revisions.drafter:id,name,initials',
            'revisions.checker:id,name,initials',
        ]);

        $row = app(\App\Services\DraftingRequestBoardService::class)->formatBoardRow($job);

        $this->assertSame('AC', $row['drafting'][0]['initials'] ?? null);
    }

    public function test_custom_workflow_status_appears_in_board_dropdown_and_groups(): void
    {
        $user = $this->adminUser();
        \App\Models\WorkflowStatus::query()->create([
            'kind' => \App\Models\WorkflowStatus::KIND_ARCHI,
            'code' => 'Completed',
            'name' => 'Completed',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where(
                    'statusOptions',
                    fn ($options) => collect($options)->contains(
                        fn ($option) => $option['value'] === 'completed'
                            && $option['label'] === 'Completed',
                    ),
                )
                ->where(
                    'statusGroupOptions',
                    fn ($options) => collect($options)->pluck('value')->all() === [
                        'new',
                        'drafting_wip',
                        'for_checking',
                        'submitted',
                        'for_invoice',
                        'cancelled',
                    ],
                ));
    }

    public function test_board_status_can_be_set_to_for_invoice_and_invoiced(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);
        $this->addBoardRevision($job, $user, $category, DraftingRequest::STATUS_SUBMITTED);

        $this->actingAs($user)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('statusOptions', fn ($options) => collect($options)->pluck('value')->contains(DraftingRequest::STATUS_FOR_INVOICE)
                    && collect($options)->pluck('value')->contains(DraftingRequest::STATUS_INVOICED)));

        foreach ([DraftingRequest::STATUS_FOR_INVOICE, DraftingRequest::STATUS_INVOICED] as $status) {
            $this->actingAs($user)
                ->patch(route('job.drafting.board.update', $job), ['status' => $status])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame($status, $job->fresh()->status);

            $row = app(\App\Services\DraftingRequestBoardService::class)
                ->formatBoardRow($job->fresh()->load(['revisions', 'assignments']));
            $this->assertSame($status, $row['status']);
        }
    }

    public function test_for_invoice_section_includes_invoiced_paid_and_completed(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();

        $statuses = [
            DraftingRequest::STATUS_FOR_INVOICE,
            DraftingRequest::STATUS_INVOICED,
            DraftingRequest::STATUS_PAID,
            'completed',
        ];

        $jobs = [];
        foreach ($statuses as $index => $status) {
            $job = $this->createApmJob($user, $storeyLevel, $category);
            $job->update([
                'status' => $status,
                'site_address' => 'Invoice Group '.$index,
            ]);
            $this->addBoardRevision($job, $user, $category, $status);
            $jobs[$status] = $job;
        }

        $this->actingAs($user)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->where('paginatedStatusGroups.4.status', DraftingRequest::STATUS_FOR_INVOICE)
                ->where('paginatedStatusGroups.4.pagination.total', 4)
                ->where(
                    'paginatedStatusGroups.4.pagination.data',
                    fn ($rows) => collect($statuses)->every(
                        fn (string $status) => collect($rows)->contains(
                            fn ($row) => $row['id'] === $jobs[$status]->id
                                && $row['status'] === $status,
                        ),
                    ),
                ));
    }

    public function test_board_shows_latest_revision_drafter_and_checker_without_hours(): void
    {
        $admin = $this->adminUser();
        $oldDrafter = User::factory()->create([
            'role_id' => Role::query()->where('slug', 'admin')->value('id'),
            'name' => 'Alex Maker',
            'initials' => 'AM',
        ]);
        $drafter = User::factory()->create([
            'role_id' => Role::query()->where('slug', 'admin')->value('id'),
            'name' => 'New Drafter',
            'initials' => 'ND',
        ]);
        $checker = User::factory()->create([
            'role_id' => Role::query()->where('slug', 'admin')->value('id'),
            'name' => 'New Checker',
            'initials' => 'NC',
        ]);
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($admin, $storeyLevel, $category);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $admin->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'drafter_user_id' => $oldDrafter->id,
            'drafter_initials' => 'AM',
            'drafting_hours' => 4,
        ]);
        $latest = DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $admin->id,
            'code' => $job->jobNumber().'-02',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_NEW,
            'drafter_user_id' => $drafter->id,
            'drafter_initials' => 'ND',
            'checker_user_id' => $checker->id,
            'checker_initials' => 'NC',
        ]);

        DraftingRequestAssignment::query()->create([
            'drafting_request_id' => $job->id,
            'role' => DraftingRequestAssignment::ROLE_DRAFTING,
            'slot' => 0,
            'user_id' => $oldDrafter->id,
            'hours' => 4,
        ]);

        $this->actingAs($admin)
            ->patch(route('job.drafting.revisions.update', [$job, $latest]), [
                'code' => $latest->code,
                'log_date' => now()->toDateString(),
                'category' => $category->code,
                'status' => DraftingRequest::STATUS_NEW,
                'drafter_user_id' => $drafter->id,
                'checker_user_id' => $checker->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $assignment = DraftingRequestAssignment::query()
            ->where('drafting_request_id', $job->id)
            ->where('role', DraftingRequestAssignment::ROLE_DRAFTING)
            ->where('slot', 0)
            ->first();
        $checking = DraftingRequestAssignment::query()
            ->where('drafting_request_id', $job->id)
            ->where('role', DraftingRequestAssignment::ROLE_CHECKING)
            ->where('slot', 0)
            ->first();

        $this->assertSame($drafter->id, $assignment?->user_id);
        $this->assertSame($checker->id, $checking?->user_id);

        $job->load([
            'assignments.user:id,name,initials',
            'revisions.drafter:id,name,initials',
            'revisions.checker:id,name,initials',
        ]);

        $row = app(\App\Services\DraftingRequestBoardService::class)->formatBoardRow($job);

        $this->assertSame('ND', $row['drafting'][0]['initials'] ?? null);
        $this->assertSame('NC', $row['checking'][0]['initials'] ?? null);
    }

    public function test_board_assign_creates_primary_revision_when_missing(): void
    {
        $user = $this->adminUser();
        $drafter = User::factory()->create([
            'role_id' => Role::query()->where('slug', 'admin')->value('id'),
        ]);
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);

        $this->assertSame(0, $job->revisions()->count());

        $this->actingAs($user)->patch(
            route('job.drafting.assignments.update', $job),
            [
                'role' => DraftingRequestAssignment::ROLE_DRAFTING,
                'slot' => 0,
                'user_id' => $drafter->id,
                'hours' => 4,
            ],
        )->assertRedirect();

        $revision = DraftingRequestRevision::query()
            ->where('drafting_request_id', $job->id)
            ->first();

        $this->assertNotNull($revision);
        $this->assertSame($job->jobNumber().'-01', $revision->code);
        $this->assertSame($drafter->id, $revision->drafter_user_id);
    }

    public function test_board_clear_slot_zero_clears_revision_staff_fields(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);

        $revision = DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'drafter_user_id' => $user->id,
            'drafter_initials' => 'AD',
            'drafting_hours' => 8,
            'status' => DraftingRequest::STATUS_ASSIGNED,
        ]);

        DraftingRequestAssignment::query()->create([
            'drafting_request_id' => $job->id,
            'role' => DraftingRequestAssignment::ROLE_DRAFTING,
            'slot' => 0,
            'user_id' => $user->id,
            'hours' => 8,
        ]);

        $this->actingAs($user)->patch(
            route('job.drafting.assignments.update', $job),
            [
                'role' => DraftingRequestAssignment::ROLE_DRAFTING,
                'slot' => 0,
                'user_id' => null,
                'hours' => null,
            ],
        )->assertRedirect();

        $revision->refresh();
        $this->assertNull($revision->drafter_user_id);
        $this->assertNull($revision->drafter_initials);
        $this->assertNull($revision->drafting_hours);
    }

    public function test_board_status_change_syncs_to_latest_revision(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);

        $revision = DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_NEW,
        ]);

        $this->actingAs($user)->patch(
            route('job.drafting.board.update', $job),
            ['status' => DraftingRequest::STATUS_DRAFTING_WIP],
        )->assertRedirect();

        $job->refresh();
        $revision->refresh();

        $this->assertSame(DraftingRequest::STATUS_DRAFTING_WIP, $job->status);
        $this->assertSame(DraftingRequest::STATUS_DRAFTING_WIP, $revision->status);
    }

    public function test_board_cancelled_status_moves_to_cancelled_group(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);
        $this->addBoardRevision($job, $user, $category, DraftingRequest::STATUS_NEW);

        $this->actingAs($user)
            ->from(route('job.list'))
            ->patch(route('job.drafting.board.update', $job), [
                'status' => DraftingRequest::STATUS_CANCELLED,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertSame(DraftingRequest::STATUS_CANCELLED, $job->status);

        $this->actingAs($user)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->where('paginatedStatusGroups', function ($groups) use ($job) {
                    $cancelled = collect($groups)->firstWhere('status', DraftingRequest::STATUS_CANCELLED);

                    return $cancelled
                        && (int) data_get($cancelled, 'pagination.total') === 1
                        && (int) data_get($cancelled, 'pagination.data.0.id') === $job->id;
                }));
    }

    public function test_board_exposes_add_revision_control_for_eligible_jobs(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_NEW,
        ]);

        $this->actingAs($user)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->has('jobs.data', 1)
                ->where('jobs.data.0.can_add_revision', true)
                ->has('categoryOptions'));
    }

    public function test_job_list_status_options_fold_assigned_on_hold_query_into_design_wip(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);
        $job->update(['status' => DraftingRequest::STATUS_ASSIGNED]);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_ASSIGNED,
        ]);

        $this->actingAs($user)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->where(
                    'statusOptions',
                    fn ($options) => collect($options)->pluck('value')->contains('paid')
                        && collect($options)->pluck('value')->contains('for_invoice'),
                )
                ->where('statusGroupOptions', [
                    ['value' => 'new', 'label' => 'New'],
                    ['value' => 'drafting_wip', 'label' => 'Work In Progress'],
                    ['value' => 'for_checking', 'label' => 'For Checking'],
                    ['value' => 'submitted', 'label' => 'Submitted'],
                    ['value' => 'for_invoice', 'label' => 'For Invoice'],
                    ['value' => 'cancelled', 'label' => 'Cancelled'],
                ])
                ->where('jobs.data.0.id', $job->id)
                ->where('jobs.data.0.status', DraftingRequest::STATUS_ASSIGNED));
    }

    public function test_job_list_paginates_each_status_group_independently(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();

        foreach (range(1, 11) as $index) {
            $job = $this->createApmJob($user, $storeyLevel, $category);
            $job->update([
                'site_address' => 'New Job '.$index,
                'requested_at' => now()->subMinutes($index),
            ]);
            $this->addBoardRevision($job, $user, $category, DraftingRequest::STATUS_NEW);
        }

        $forChecking = $this->createApmJob($user, $storeyLevel, $category);
        $forChecking->update([
            'status' => DraftingRequest::STATUS_FOR_CHECKING,
            'site_address' => 'Checking Job',
        ]);
        $this->addBoardRevision(
            $forChecking,
            $user,
            $category,
            DraftingRequest::STATUS_FOR_CHECKING,
        );

        $this->actingAs($user)
            ->get(route('job.list', ['page_new' => 2, 'per_page' => 10]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->has('paginatedStatusGroups', 6)
                ->where('paginatedStatusGroups.0.status', DraftingRequest::STATUS_NEW)
                ->where('paginatedStatusGroups.0.pagination.current_page', 2)
                ->where('paginatedStatusGroups.0.pagination.total', 11)
                ->has('paginatedStatusGroups.0.pagination.data', 1)
                ->where('paginatedStatusGroups.1.status', DraftingRequest::STATUS_DRAFTING_WIP)
                ->where('paginatedStatusGroups.1.pagination.current_page', 1)
                ->where('paginatedStatusGroups.2.status', DraftingRequest::STATUS_FOR_CHECKING)
                ->where('paginatedStatusGroups.2.pagination.current_page', 1)
                ->where('paginatedStatusGroups.2.pagination.total', 1)
                ->has('paginatedStatusGroups.2.pagination.data', 1));
    }

    public function test_apm_for_checking_section_includes_every_spelling_and_ignores_page_size(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();

        $labelled = $this->createApmJob($user, $storeyLevel, $category);
        $labelled->update([
            'status' => 'For Checking',
            'site_address' => 'Labelled Checking Job',
        ]);
        $this->addBoardRevision($labelled, $user, $category, 'For Checking');

        foreach (range(1, 6) as $index) {
            $job = $this->createApmJob($user, $storeyLevel, $category);
            $job->update([
                'status' => DraftingRequest::STATUS_FOR_CHECKING,
                'site_address' => 'Checking Job '.$index,
            ]);
            $this->addBoardRevision(
                $job,
                $user,
                $category,
                DraftingRequest::STATUS_FOR_CHECKING,
            );
        }

        $this->actingAs($user)
            ->get(route('job.list', ['per_page' => 5]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->where('paginatedStatusGroups.2.status', DraftingRequest::STATUS_FOR_CHECKING)
                ->where('paginatedStatusGroups.2.pagination.total', 7)
                ->has('paginatedStatusGroups.2.pagination.data', 7)
                ->where(
                    'paginatedStatusGroups.2.pagination.data',
                    fn ($rows) => collect($rows)->contains(
                        fn ($row) => $row['id'] === $labelled->id
                            && $row['status'] === DraftingRequest::STATUS_FOR_CHECKING,
                    ),
                ));
    }

    public function test_area_size_edit_on_older_revision_saves_without_touching_job_status(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);
        $job->forceFill(['status' => DraftingRequest::STATUS_ASSIGNED])->save();

        $older = DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->subMonth()->toDateString(),
            'category' => 'Legacy category',
            'status' => 'Submitted',
            'area_size' => '203.74',
        ]);
        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-02',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_ASSIGNED,
        ]);

        $this->actingAs($user)
            ->from(route('job.drafting.show', $job))
            ->patch(route('job.drafting.revisions.update', [$job, $older]), [
                'area_size' => '210.5',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $older->refresh();
        $this->assertSame('210.5', $older->area_size);
        $this->assertSame('Submitted', $older->status);
        $this->assertSame(DraftingRequest::STATUS_ASSIGNED, $job->fresh()->status);
    }

    public function test_editing_revision_vo_saves_on_the_row_and_latest_syncs_the_job(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);
        $job->forceFill(['vo_hours' => 1])->save();

        $older = DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'vo_hours' => 1,
        ]);
        $latest = DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-02',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_NEW,
            'vo_hours' => null,
        ]);

        $payload = [
            'code' => $older->code,
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'vo_hours' => 3.5,
        ];

        $this->actingAs($user)
            ->patch(route('job.drafting.revisions.update', [$job, $older]), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('3.50', (string) $older->fresh()->vo_hours);
        $this->assertSame('1.00', (string) $job->fresh()->vo_hours);

        $this->actingAs($user)
            ->patch(route('job.drafting.revisions.update', [$job, $latest]), [
                'code' => $latest->code,
                'log_date' => now()->toDateString(),
                'category' => $category->code,
                'status' => DraftingRequest::STATUS_NEW,
                'vo_hours' => 2,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('2.00', (string) $latest->fresh()->vo_hours);
        $this->assertSame('2.00', (string) $job->fresh()->vo_hours);
        $this->assertSame('3.50', (string) $older->fresh()->vo_hours);
    }

    public function test_design_add_item_vo_hours_show_on_project_info(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);
        $job->forceFill([
            'workflow_stage' => DraftingRequest::STAGE_DESIGN,
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'vo_hours' => 4.5,
        ])->save();

        $previous = DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'vo_hours' => null,
        ]);

        $this->actingAs($user)
            ->post(route('job.board.add.quick', $job), [
                'board' => 'design',
                'code' => $job->jobNumber().'-02',
                'log_date' => now()->toDateString(),
                'category' => $category->code,
                'status' => DraftingRequest::STATUS_NEW,
                'vo_hours' => 6.25,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $job->refresh();
        $previous->refresh();
        $latest = DraftingRequestRevision::query()
            ->where('drafting_request_id', $job->id)
            ->where('code', $job->jobNumber().'-02')
            ->first();

        $this->assertSame('6.25', (string) $job->vo_hours);
        $this->assertSame('4.50', (string) $previous->vo_hours);
        $this->assertNotNull($latest);
        $this->assertSame('6.25', (string) $latest->vo_hours);

        $rows = collect(app(\App\Services\DraftingJobShowService::class)->revisionsFor($job))
            ->keyBy('id');
        $this->assertSame('4.5', $rows[$previous->id]['vo_hours']);
        $this->assertSame('6.25', $rows[$latest->id]['vo_hours']);
    }

    public function test_board_vo_edit_syncs_the_latest_revision_on_project_info(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);
        $job->forceFill([
            'workflow_stage' => DraftingRequest::STAGE_DESIGN,
            'vo_hours' => 0,
        ])->save();

        $latest = DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_NEW,
            'vo_hours' => 0,
        ]);

        $this->actingAs($user)
            ->patch(route('job.drafting.board.update', $job), [
                'vo_hours' => 3.5,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('3.50', (string) $job->fresh()->vo_hours);
        $this->assertSame('3.50', (string) $latest->fresh()->vo_hours);

        $rows = collect(app(\App\Services\DraftingJobShowService::class)->revisionsFor($job->fresh()))
            ->keyBy('id');
        $this->assertSame('3.5', $rows[$latest->id]['vo_hours']);
    }

    public function test_masterlist_sorts_status_and_accounting_asc_and_desc(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();

        $create = function (string $address, string $status, ?string $accounting) use ($user, $storeyLevel, $category) {
            $job = DraftingRequest::query()->create([
                'user_id' => $user->id,
                'status' => $status,
                'review_status' => DraftingRequest::REVIEW_ACCEPTED,
                'workflow_stage' => DraftingRequest::STAGE_MASTERLIST,
                'requested_at' => now(),
                'your_name' => 'Client',
                'company_name' => 'Co',
                'email' => strtolower(str_replace(' ', '', $address)).'@example.com',
                'site_address' => $address,
                'site_owner_name' => 'Owner',
                'storey_level_id' => $storeyLevel->id,
                'crm_category_id' => $category->id,
                'ceiling_heights' => '2700',
                'ndis_sda' => false,
            ]);

            if ($accounting !== null) {
                DraftingRequestAccountEntry::query()->create([
                    'drafting_request_id' => $job->id,
                    'user_id' => $user->id,
                    'kind' => DraftingRequestAccountEntry::KIND_INVOICE,
                    'number' => 'INV-'.$job->id,
                    'category' => 'WD',
                    'status' => $accounting,
                ]);
            }

            return $job;
        };

        $create('Submitted Paid', DraftingRequest::STATUS_SUBMITTED, 'Paid');
        $create('New Quote', DraftingRequest::STATUS_NEW, 'For Quote');
        $create('Query Blank', DraftingRequest::STATUS_QUERY, null);
        $create('Wip Job', DraftingRequest::STATUS_DRAFTING_WIP, 'Revised');

        $addresses = fn ($page) => collect($page['draftingRequests']['data'] ?? [])
            ->pluck('job')
            ->values()
            ->all();

        $this->actingAs($user)
            ->get(route('job.masterlist', [
                'sort' => 'status',
                'direction' => 'asc',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.sort', 'status')
                ->where('filters.direction', 'asc')
                ->where('draftingRequests.data', fn ($rows) => $addresses(['draftingRequests' => ['data' => $rows]]) === [
                    'New Quote',
                    'Query Blank',
                    'Submitted Paid',
                    'Wip Job',
                ]));

        $this->actingAs($user)
            ->get(route('job.masterlist', [
                'sort' => 'accounting',
                'direction' => 'desc',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.sort', 'accounting')
                ->where('filters.direction', 'desc')
                ->where('draftingRequests.data', fn ($rows) => $addresses(['draftingRequests' => ['data' => $rows]]) === [
                    'Wip Job',
                    'Submitted Paid',
                    'New Quote',
                    'Query Blank',
                ]));
    }

    public function test_apm_and_dpm_boards_show_one_drafting_and_checking_column(): void
    {
        $user = $this->adminUser();

        $this->actingAs($user)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->where('draftingSlotCount', 1)
                ->where('checkingSlotCount', 1));

        $this->actingAs($user)
            ->get(route('design.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->where('draftingSlotCount', 1)
                ->where('checkingSlotCount', 1));
    }

    public function test_dashboard_for_checking_table_lists_every_job(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();

        $labelled = $this->createApmJob($user, $storeyLevel, $category);
        $labelled->update([
            'status' => 'For Checking',
            'site_address' => 'Labelled Checking Job',
        ]);
        $this->addBoardRevision($labelled, $user, $category, 'For Checking');

        $ids = [$labelled->id];
        foreach (range(1, 6) as $index) {
            $job = $this->createApmJob($user, $storeyLevel, $category);
            $job->update([
                'status' => DraftingRequest::STATUS_FOR_CHECKING,
                'site_address' => 'Checking Job '.$index,
            ]);
            $this->addBoardRevision(
                $job,
                $user,
                $category,
                DraftingRequest::STATUS_FOR_CHECKING,
            );
            $ids[] = $job->id;
        }

        $other = $this->createApmJob($user, $storeyLevel, $category);
        $other->update([
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'site_address' => 'Submitted Job',
        ]);
        $this->addBoardRevision(
            $other,
            $user,
            $category,
            DraftingRequest::STATUS_SUBMITTED,
        );

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->has('boardPreviewJobs', 7)
                ->where(
                    'boardPreviewJobs',
                    fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all()
                        === collect($ids)->sort()->values()->all(),
                ));
    }

    public function test_member_sees_all_apm_jobs_on_board_and_can_open_them(): void
    {
        $owner = $this->adminUser();
        $member = $this->memberUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($owner, $storeyLevel, $category);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $owner->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_NEW,
        ]);

        $this->actingAs($member)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->has('jobs.data', 1)
                ->where('jobs.data.0.id', $job->id)
                ->where('canViewAllRequests', true));

        $this->actingAs($member)
            ->get(route('job.drafting.show', $job))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Drafting/Show')
                ->where('draftingRequest.id', $job->id));
    }

    public function test_member_sees_all_masterlist_entries(): void
    {
        $owner = $this->adminUser();
        $member = $this->memberUser();
        [$storeyLevel, $category] = $this->seedLookups();

        $row = DraftingRequest::query()->create([
            'user_id' => $owner->id,
            'status' => DraftingRequest::STATUS_NEW,
            'review_status' => DraftingRequest::REVIEW_ACCEPTED,
            'workflow_stage' => DraftingRequest::STAGE_MASTERLIST,
            'requested_at' => now(),
            'your_name' => 'Owner Client',
            'company_name' => 'Owner Co',
            'email' => 'owner@example.com',
            'site_address' => '9 Masterlist St',
            'site_owner_name' => 'Owner',
            'storey_level_id' => $storeyLevel->id,
            'crm_category_id' => $category->id,
            'ceiling_heights' => '2700',
            'ndis_sda' => false,
        ]);

        $this->actingAs($member)
            ->get(route('job.masterlist'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Masterlist/Index')
                ->has('draftingRequests.data', 1)
                ->where('draftingRequests.data.0.id', $row->id));

        $this->actingAs($member)
            ->get(route('job.masterlist.show', $row))
            ->assertOk();
    }

    public function test_board_checking_slot_zero_syncs_checker_and_hours(): void
    {
        $user = $this->adminUser();
        $checker = User::factory()->create([
            'role_id' => Role::query()->where('slug', 'admin')->value('id'),
        ]);
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_NEW,
        ]);

        $this->actingAs($user)->patch(
            route('job.drafting.assignments.update', $job),
            [
                'role' => DraftingRequestAssignment::ROLE_CHECKING,
                'slot' => 0,
                'user_id' => $checker->id,
                'hours' => 3,
            ],
        )->assertRedirect();

        $revision = DraftingRequestRevision::query()
            ->where('drafting_request_id', $job->id)
            ->first();

        $this->assertSame($checker->id, $revision->checker_user_id);
        $this->assertSame('3.00', (string) $revision->checking_hours);
        $this->assertNotNull($revision->checker_initials);
    }

    public function test_changing_lead_number_rebases_revision_codes(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);
        $job->forceFill([
            'lead_number' => '26011',
            'status' => DraftingRequest::STATUS_ASSIGNED,
        ])->save();
        $job->crmCategories()->sync([$category->id]);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => '26011-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_ASSIGNED,
        ]);
        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => '26011-02',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => DraftingRequest::STATUS_ASSIGNED,
        ]);

        $response = $this->actingAs($user)->from(route('job.drafting.show', $job))->patch(
            route('job.drafting.update', $job),
            [
                'section' => 'job',
                'lead_number' => '27000',
                'status' => DraftingRequest::STATUS_ASSIGNED,
                'storey_level_id' => $storeyLevel->id,
                'crm_category_ids' => [$category->id],
                'crm_category_id' => $category->id,
                'site_address' => $job->site_address,
                'site_owner_name' => $job->site_owner_name,
                'ndis_sda' => false,
                'ceiling_heights' => $job->ceiling_heights,
                'unit_development_count' => 0,
            ],
        );

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $job->refresh();
        $this->assertSame('27000', $job->lead_number);

        $codes = DraftingRequestRevision::query()
            ->where('drafting_request_id', $job->id)
            ->orderBy('code')
            ->pluck('code')
            ->all();

        $this->assertSame(['27000-01', '27000-02'], $codes);
    }

    public function test_project_info_edit_syncs_sda_types_and_ndis_flag(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();
        $job = $this->createApmJob($user, $storeyLevel, $category);
        $job->crmCategories()->sync([$category->id]);

        $hpd = SdaType::query()->create(['code' => 'HPD', 'name' => 'High Physical Support', 'status' => 'active']);
        $ia = SdaType::query()->create(['code' => 'IA', 'name' => 'Improved Liveability', 'status' => 'active']);

        $payload = [
            'section' => 'job',
            'lead_number' => $job->jobNumber(),
            'status' => $job->status,
            'storey_level_id' => $storeyLevel->id,
            'crm_category_ids' => [$category->id],
            'crm_category_id' => $category->id,
            'site_address' => $job->site_address,
            'site_owner_name' => $job->site_owner_name,
            'ceiling_heights' => $job->ceiling_heights,
        ];

        $this->actingAs($user)
            ->from(route('job.drafting.show', $job))
            ->patch(route('job.drafting.update', $job), $payload + ['sda_type_ids' => [$hpd->id, $ia->id]])
            ->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertTrue((bool) $job->ndis_sda);
        $this->assertEqualsCanonicalizing([$hpd->id, $ia->id], $job->sdaTypes()->pluck('sda_types.id')->all());

        $this->actingAs($user)
            ->from(route('job.drafting.show', $job))
            ->patch(route('job.drafting.update', $job), $payload + ['sda_type_ids' => []])
            ->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertFalse((bool) $job->ndis_sda);
        $this->assertSame([], $job->sdaTypes()->pluck('sda_types.id')->all());
    }

    public function test_design_project_management_shows_only_design_stage_jobs(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();

        $designService = ServiceEngaging::query()->create([
            'name' => 'Design Review',
            'status' => 'active',
        ]);
        $draftingService = ServiceEngaging::query()->create([
            'name' => 'Construction Drafting',
            'status' => 'active',
        ]);

        $newJob = $this->createApmJob($user, $storeyLevel, $category);
        $newJob->serviceEngagings()->sync([$designService->id]);
        $newJob->update(['workflow_stage' => DraftingRequest::STAGE_DESIGN]);
        $this->addBoardRevision($newJob, $user, $category, DraftingRequest::STATUS_NEW);

        $assigned = $this->createApmJob($user, $storeyLevel, $category);
        $assigned->serviceEngagings()->sync([$designService->id]);
        $assigned->update([
            'workflow_stage' => DraftingRequest::STAGE_DESIGN,
            'status' => DraftingRequest::STATUS_ASSIGNED,
            'site_address' => '2 Sync St',
        ]);
        $this->addBoardRevision($assigned, $user, $category, DraftingRequest::STATUS_ASSIGNED);

        $forChecking = $this->createApmJob($user, $storeyLevel, $category);
        $forChecking->serviceEngagings()->sync([$designService->id]);
        $forChecking->update([
            'workflow_stage' => DraftingRequest::STAGE_DESIGN,
            'status' => DraftingRequest::STATUS_FOR_CHECKING,
            'site_address' => '3 Sync St',
        ]);
        $this->addBoardRevision($forChecking, $user, $category, DraftingRequest::STATUS_FOR_CHECKING);

        $submitted = $this->createApmJob($user, $storeyLevel, $category);
        $submitted->serviceEngagings()->sync([$designService->id]);
        $submitted->update([
            'workflow_stage' => DraftingRequest::STAGE_DESIGN,
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'site_address' => '4 Sync St',
        ]);
        $this->addBoardRevision($submitted, $user, $category, DraftingRequest::STATUS_SUBMITTED);

        $nonDesign = $this->createApmJob($user, $storeyLevel, $category);
        $nonDesign->serviceEngagings()->sync([$draftingService->id]);
        $nonDesign->update([
            'status' => DraftingRequest::STATUS_DRAFTING_WIP,
            'site_address' => '5 Sync St',
        ]);
        $this->addBoardRevision($nonDesign, $user, $category, DraftingRequest::STATUS_DRAFTING_WIP);

        $this->actingAs($user)
            ->get(route('design.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->where('pageTitle', 'Design Project Management')
                ->where('searchRoute', 'design.list')
                ->where('board', 'design')
                ->where('showAddFromMasterlist', true)
                ->where('statusGroupOptions', [
                    ['value' => 'new', 'label' => 'New'],
                    ['value' => 'drafting_wip', 'label' => 'Work In Progress'],
                    ['value' => 'for_checking', 'label' => 'For Checking'],
                    ['value' => 'submitted', 'label' => 'Submitted'],
                    ['value' => 'for_invoice', 'label' => 'For Invoice'],
                    ['value' => 'cancelled', 'label' => 'Cancelled'],
                ])
                ->where(
                    'statusOptions',
                    fn ($options) => collect($options)->pluck('value')->contains('paid'),
                )
                ->has('jobs.data', 4)
                ->where(
                    'jobs.data',
                    fn ($jobs) => collect($jobs)->pluck('id')->sort()->values()->all()
                        === collect([
                            $newJob->id,
                            $assigned->id,
                            $forChecking->id,
                            $submitted->id,
                        ])->sort()->values()->all()
                ));

        $this->actingAs($user)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Board')
                ->where('board', 'apm')
                ->has('jobs.data', 1)
                ->where('jobs.data.0.id', $nonDesign->id));
    }

    public function test_design_board_add_stays_on_design_list(): void
    {
        $user = $this->adminUser();
        [$storeyLevel, $category] = $this->seedLookups();

        $job = DraftingRequest::query()->create([
            'user_id' => $user->id,
            'status' => DraftingRequest::STATUS_NEW,
            'review_status' => DraftingRequest::REVIEW_ACCEPTED,
            'workflow_stage' => DraftingRequest::STAGE_MASTERLIST,
            'requested_at' => now(),
            'your_name' => 'Chen Property Group',
            'company_name' => 'Chen Property Group',
            'email' => 'chen@example.com',
            'site_address' => '19 Creek Lane, Ipswich',
            'site_owner_name' => 'Owner',
            'storey_level_id' => $storeyLevel->id,
            'crm_category_id' => $category->id,
            'ceiling_heights' => '2700',
            'ndis_sda' => false,
        ]);

        $response = $this->actingAs($user)
            ->from(route('design.list'))
            ->post(route('job.board.add.quick', $job), [
                'board' => 'design',
                'code' => $job->jobNumber().'-01',
                'log_date' => now()->toDateString(),
                'category' => $category->code,
                'status' => DraftingRequest::STATUS_NEW,
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('design.list'));
        $response->assertSessionHas('status', 'design-masterlist-forwarded');

        $job->refresh();
        $this->assertSame(DraftingRequest::STAGE_DESIGN, $job->workflow_stage);

        $this->actingAs($user)
            ->get(route('design.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('jobs.data', 1)
                ->where('jobs.data.0.id', $job->id));

        $this->actingAs($user)
            ->get(route('job.list'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('jobs.data', 0));
    }

    private function adminUser(): User
    {
        $adminRoleId = Role::query()->where('slug', 'admin')->value('id');

        return User::factory()->create([
            'role_id' => $adminRoleId,
        ]);
    }

    private function memberUser(): User
    {
        $memberRoleId = Role::query()->where('slug', 'user')->value('id');

        return User::factory()->create([
            'role_id' => $memberRoleId,
        ]);
    }

    /**
     * @return array{0: StoreyLevel, 1: CrmCategory}
     */
    private function seedLookups(): array
    {
        $storeyLevel = StoreyLevel::query()->create([
            'code' => '2s',
            'name' => '2 storeys',
            'status' => 'active',
        ]);

        $category = CrmCategory::query()->create([
            'code' => 'WD',
            'name' => 'Working Drawings',
            'status' => 'active',
        ]);

        return [$storeyLevel, $category];
    }

    private function createApmJob(
        User $user,
        StoreyLevel $storeyLevel,
        CrmCategory $category,
    ): DraftingRequest {
        return DraftingRequest::query()->create([
            'user_id' => $user->id,
            'status' => DraftingRequest::STATUS_NEW,
            'review_status' => DraftingRequest::REVIEW_ACCEPTED,
            'workflow_stage' => DraftingRequest::STAGE_APM,
            'requested_at' => now(),
            'your_name' => 'Test Client',
            'company_name' => 'Test Co',
            'email' => 'test@example.com',
            'site_address' => '1 Sync St',
            'site_owner_name' => 'Owner',
            'storey_level_id' => $storeyLevel->id,
            'crm_category_id' => $category->id,
            'ceiling_heights' => '2700',
            'ndis_sda' => false,
        ]);
    }

    private function addBoardRevision(
        DraftingRequest $job,
        User $user,
        CrmCategory $category,
        string $status,
    ): void {
        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $user->id,
            'code' => $job->jobNumber().'-01',
            'log_date' => now()->toDateString(),
            'category' => $category->code,
            'status' => $status,
        ]);
    }
}
