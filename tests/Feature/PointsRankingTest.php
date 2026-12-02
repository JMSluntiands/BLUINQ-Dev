<?php

namespace Tests\Feature;

use App\Models\CrmCategory;
use App\Models\DraftingRequest;
use App\Models\DraftingRequestRevision;
use App\Models\Role;
use App\Models\ScoringRule;
use App\Models\StoreyLevel;
use App\Models\User;
use App\Services\DraftingRequestBoardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class PointsRankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_points_ranking_sums_scoring_rules_by_drafter(): void
    {
        $admin = $this->adminUser();
        $top = User::factory()->create(['name' => 'Top Drafter', 'initials' => 'TD']);
        $second = User::factory()->create(['name' => 'Second Drafter', 'initials' => 'SD']);
        [$storeyLevel, $category] = $this->seedLookups();

        ScoringRule::query()->updateOrCreate(['type' => 'WD'], ['points' => 10, 'sort_order' => 1]);
        ScoringRule::query()->updateOrCreate(['type' => 'FX'], ['points' => 1, 'sort_order' => 5]);
        ScoringRule::query()->updateOrCreate(['type' => 'OTHER'], ['points' => 2, 'sort_order' => 10]);

        $job = DraftingRequest::query()->create([
            'user_id' => $admin->id,
            'status' => 'completed',
            'review_status' => DraftingRequest::REVIEW_ACCEPTED,
            'workflow_stage' => DraftingRequest::STAGE_APM,
            'requested_at' => now(),
            'your_name' => 'Leader',
            'company_name' => 'Leader Co',
            'email' => 'leader@example.com',
            'site_address' => '1 Leader St',
            'site_owner_name' => 'Owner',
            'storey_level_id' => $storeyLevel->id,
            'crm_category_id' => $category->id,
            'ceiling_heights' => '2700',
            'ndis_sda' => false,
        ]);

        foreach ([
            [$top->id, 'WD', '2026-11-05'],
            [$top->id, 'FX', '2026-11-06'],
            [$second->id, 'FX, VO', '2026-11-07'],
            [$top->id, 'UNKNOWN', '2026-11-08'],
            [$top->id, 'WD', '2026-10-01'],
        ] as $i => [$drafterId, $code, $dateOut]) {
            DraftingRequestRevision::query()->create([
                'drafting_request_id' => $job->id,
                'user_id' => $admin->id,
                'code' => $job->jobNumber().'-0'.($i + 1),
                'log_date' => '2026-01-01',
                'submitted_date' => $dateOut,
                'category' => $code,
                'status' => 'completed',
                'drafter_user_id' => $drafterId,
                'drafting_hours' => 1,
            ]);
        }

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $admin->id,
            'code' => $job->jobNumber().'-99',
            'log_date' => '2026-11-15',
            'submitted_date' => null,
            'category' => 'WD',
            'status' => 'completed',
            'drafter_user_id' => $top->id,
            'drafting_hours' => 1,
        ]);

        $job->forceFill(['date_out' => '2026-11-12'])->save();

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $admin->id,
            'code' => $job->jobNumber().'-08',
            'log_date' => '2026-11-01',
            'submitted_date' => null,
            'category' => 'FX',
            'status' => 'completed',
            'drafter_user_id' => $top->id,
            'drafting_hours' => 1,
        ]);

        $excluded = DraftingRequest::query()->create([
            'user_id' => $admin->id,
            'status' => DraftingRequest::STATUS_INVOICED,
            'review_status' => DraftingRequest::REVIEW_ACCEPTED,
            'workflow_stage' => DraftingRequest::STAGE_APM,
            'requested_at' => now(),
            'your_name' => 'Leader',
            'company_name' => 'Leader Co',
            'email' => 'leader@example.com',
            'site_address' => '2 Invoice St',
            'site_owner_name' => 'Owner',
            'storey_level_id' => $storeyLevel->id,
            'crm_category_id' => $category->id,
            'ceiling_heights' => '2700',
            'ndis_sda' => false,
            'date_out' => '2026-11-20',
        ]);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $excluded->id,
            'user_id' => $admin->id,
            'code' => $excluded->jobNumber().'-01',
            'log_date' => '2026-01-01',
            'submitted_date' => '2026-11-20',
            'category' => 'WD',
            'status' => DraftingRequest::STATUS_INVOICED,
            'drafter_user_id' => $top->id,
            'drafting_hours' => 1,
        ]);

        $payload = app(DraftingRequestBoardService::class)
            ->pointsRankingPayload('2026-11-01', '2026-11-30');

        $this->assertSame('2026-11-01', $payload['from']);
        $this->assertSame('2026-11-30', $payload['to']);
        $this->assertSame('Nov 1, 2026 – Nov 30, 2026', $payload['label']);
        $this->assertCount(2, $payload['ranking']);
        $this->assertSame($top->id, $payload['ranking'][0]['user_id']);
        $this->assertSame(14, $payload['ranking'][0]['points']); // 10 + 1 + 2(OTHER) + job Date Out FX
        $this->assertSame(4, $payload['ranking'][0]['revisions']);
        $this->assertSame([
            ['type' => 'WD', 'points' => 10, 'date_out' => '2026-11-05'],
            ['type' => 'FX', 'points' => 1, 'date_out' => '2026-11-06'],
            ['type' => 'OTHER', 'points' => 2, 'date_out' => '2026-11-08'],
            ['type' => 'FX', 'points' => 1, 'date_out' => '2026-11-12'],
        ], array_map(
            fn (array $item) => [
                'type' => $item['type'],
                'points' => $item['points'],
                'date_out' => $item['date_out'],
            ],
            $payload['ranking'][0]['items'],
        ));
        $this->assertSame($second->id, $payload['ranking'][1]['user_id']);
        $this->assertSame(1, $payload['ranking'][1]['points']); // first token FX
    }

    public function test_admin_can_open_ranking_page(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->get(route('job.ranking', [
                'from' => '2026-11-01',
                'to' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Job/Ranking')
                ->has('ranking')
                ->where('ranking.from', '2026-11-01')
                ->where('ranking.to', '2026-11-30')
                ->where('ranking.label', 'Nov 1, 2026 – Nov 30, 2026'));
    }

    public function test_member_without_permission_cannot_open_ranking(): void
    {
        $permissionId = \Illuminate\Support\Facades\DB::table('permissions')
            ->where('slug', 'job.ranking.view')
            ->value('id');

        if ($permissionId) {
            \Illuminate\Support\Facades\DB::table('permission_role')
                ->where('role', 'user')
                ->where('permission_id', $permissionId)
                ->delete();
        }

        $memberRoleId = Role::query()->where('slug', 'user')->value('id');
        $member = User::factory()->create([
            'role_id' => $memberRoleId,
        ]);

        $this->actingAs($member)
            ->get(route('job.ranking'))
            ->assertForbidden();
    }

    /**
     * @return array{0: StoreyLevel, 1: CrmCategory}
     */
    private function seedLookups(): array
    {
        $storeyLevel = StoreyLevel::query()->create([
            'name' => 'Single',
            'code' => 'S',
            'status' => 'active',
        ]);

        $category = CrmCategory::query()->create([
            'code' => 'WD',
            'name' => 'Working Drawings',
            'status' => 'active',
        ]);

        return [$storeyLevel, $category];
    }

    private function adminUser(): User
    {
        $adminRoleId = Role::query()->where('slug', 'admin')->value('id');

        return User::factory()->create([
            'role_id' => $adminRoleId,
        ]);
    }
}
