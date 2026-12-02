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
            'status' => DraftingRequest::STATUS_SUBMITTED,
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
                'status' => DraftingRequest::STATUS_SUBMITTED,
                'drafter_user_id' => $drafterId,
                'drafting_hours' => 1,
            ]);
        }

        // Own Date Out outside the range — must not count even if job Date Out is later.
        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $admin->id,
            'code' => $job->jobNumber().'-99',
            'log_date' => '2026-11-15',
            'submitted_date' => '2026-10-15',
            'category' => 'WD',
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'drafter_user_id' => $top->id,
            'drafting_hours' => 1,
        ]);

        $job->forceFill(['date_out' => '2026-11-12'])->save();

        // Blank revision Date Out falls back to job Date Out for any revision.
        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $admin->id,
            'code' => $job->jobNumber().'-07',
            'log_date' => '2026-11-01',
            'submitted_date' => null,
            'category' => 'FX',
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'drafter_user_id' => $top->id,
            'drafting_hours' => 1,
        ]);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $job->id,
            'user_id' => $admin->id,
            'code' => $job->jobNumber().'-08',
            'log_date' => '2026-11-02',
            'submitted_date' => null,
            'category' => 'FX',
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'drafter_user_id' => $top->id,
            'drafting_hours' => 1,
        ]);

        $outsideRange = DraftingRequest::query()->create([
            'user_id' => $admin->id,
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'review_status' => DraftingRequest::REVIEW_ACCEPTED,
            'workflow_stage' => DraftingRequest::STAGE_APM,
            'requested_at' => now(),
            'your_name' => 'Leader',
            'company_name' => 'Leader Co',
            'email' => 'leader@example.com',
            'site_address' => '2 Outside St',
            'site_owner_name' => 'Owner',
            'storey_level_id' => $storeyLevel->id,
            'crm_category_id' => $category->id,
            'ceiling_heights' => '2700',
            'ndis_sda' => false,
            'date_out' => '2026-10-20',
        ]);

        DraftingRequestRevision::query()->create([
            'drafting_request_id' => $outsideRange->id,
            'user_id' => $admin->id,
            'code' => $outsideRange->jobNumber().'-01',
            'log_date' => '2026-11-20',
            'submitted_date' => '2026-10-20',
            'category' => 'WD',
            'status' => DraftingRequest::STATUS_SUBMITTED,
            'drafter_user_id' => $top->id,
            'drafting_hours' => 1,
        ]);

        $payload = app(DraftingRequestBoardService::class)
            ->pointsRankingPayload('2026-11-01', '2026-11-30');

        $this->assertSame('2026-11-01', $payload['from']);
        $this->assertSame('2026-11-30', $payload['to']);
        $this->assertSame('Nov 1, 2026 – Nov 30, 2026', $payload['label']);
        $this->assertContains('WD', $payload['types']);
        $this->assertContains('FX', $payload['types']);
        $this->assertContains('OTHER', $payload['types']);
        $this->assertCount(2, $payload['ranking']);
        $this->assertSame($top->id, $payload['ranking'][0]['user_id']);
        // Rule points 15 (10+1+2+1+1) + 5 revisions = 20 spreadsheet Total Points
        $this->assertSame(15, $payload['ranking'][0]['rule_points']);
        $this->assertSame(5, $payload['ranking'][0]['revisions']);
        $this->assertSame(20, $payload['ranking'][0]['points']);
        $this->assertSame(1, $payload['ranking'][0]['rank']);
        $this->assertSame([
            'FX' => 3,
            'OTHER' => 1,
            'WD' => 1,
        ], $payload['ranking'][0]['counts']);
        $this->assertSame([
            'FX' => 3,
            'OTHER' => 2,
            'WD' => 10,
        ], $payload['ranking'][0]['breakdown']);
        $this->assertSame([
            ['type' => 'WD', 'points' => 10, 'date_out' => '2026-11-05'],
            ['type' => 'FX', 'points' => 1, 'date_out' => '2026-11-06'],
            ['type' => 'OTHER', 'points' => 2, 'date_out' => '2026-11-08'],
            ['type' => 'FX', 'points' => 1, 'date_out' => '2026-11-12'],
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
        $this->assertSame(1, $payload['ranking'][1]['rule_points']); // first token FX
        $this->assertSame(1, $payload['ranking'][1]['revisions']);
        $this->assertSame(2, $payload['ranking'][1]['points']); // 1 rule + 1 count
        $this->assertSame(2, $payload['ranking'][1]['rank']);
    }

    public function test_ranking_total_points_match_spreadsheet_count_plus_rule_points(): void
    {
        $admin = $this->adminUser();
        $via = User::factory()->create(['name' => 'Via Bernadette', 'initials' => 'VB']);
        $dave = User::factory()->create(['name' => 'Dave', 'initials' => 'DD']);
        $fatima = User::factory()->create(['name' => 'Fatima', 'initials' => 'FF']);
        $rodmar = User::factory()->create(['name' => 'Rodmar', 'initials' => 'RR']);
        [$storeyLevel, $category] = $this->seedLookups();

        ScoringRule::query()->updateOrCreate(['type' => 'FX'], ['points' => 1, 'sort_order' => 5]);
        ScoringRule::query()->updateOrCreate(['type' => 'OTHER'], ['points' => 2, 'sort_order' => 10]);

        $makeJob = function (User $drafter, array $types) use ($admin, $storeyLevel, $category): void {
            $job = DraftingRequest::query()->create([
                'user_id' => $admin->id,
                'status' => DraftingRequest::STATUS_SUBMITTED,
                'review_status' => DraftingRequest::REVIEW_ACCEPTED,
                'workflow_stage' => DraftingRequest::STAGE_APM,
                'requested_at' => now(),
                'your_name' => 'Leader',
                'company_name' => 'Leader Co',
                'email' => 'leader@example.com',
                'site_address' => $drafter->name.' St',
                'site_owner_name' => 'Owner',
                'storey_level_id' => $storeyLevel->id,
                'crm_category_id' => $category->id,
                'ceiling_heights' => '2700',
                'ndis_sda' => false,
            ]);

            foreach ($types as $i => $type) {
                DraftingRequestRevision::query()->create([
                    'drafting_request_id' => $job->id,
                    'user_id' => $admin->id,
                    'code' => $job->jobNumber().'-'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                    'log_date' => '2026-01-01',
                    'submitted_date' => '2026-11-'.str_pad((string) min(28, $i + 1), 2, '0', STR_PAD_LEFT),
                    'category' => $type,
                    'status' => DraftingRequest::STATUS_SUBMITTED,
                    'drafter_user_id' => $drafter->id,
                    'drafting_hours' => 1,
                ]);
            }
        };

        $makeJob($dave, array_fill(0, 14, 'FX'));
        $makeJob($via, [...array_fill(0, 4, 'FX'), ...array_fill(0, 5, 'UNKNOWN')]);
        $makeJob($fatima, ['FX']);
        $makeJob($rodmar, ['FX']);

        $payload = app(DraftingRequestBoardService::class)
            ->pointsRankingPayload('2026-11-01', '2026-11-30');

        $this->assertSame([
            ['name' => 'Dave', 'points' => 28, 'rank' => 1],
            ['name' => 'Via Bernadette', 'points' => 23, 'rank' => 2],
            ['name' => 'Fatima', 'points' => 2, 'rank' => 3],
            ['name' => 'Rodmar', 'points' => 2, 'rank' => 3],
        ], array_map(
            fn (array $row) => [
                'name' => $row['name'],
                'points' => $row['points'],
                'rank' => $row['rank'],
            ],
            $payload['ranking'],
        ));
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
