<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\ScoringRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScoringRuleSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_and_update_scoring_rules(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->get(route('settings.scoring-rules.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/ScoringRules/Index')
                ->has('rules', 10)
                ->where('rules.0.type', 'WD')
                ->where('rules.0.points', 10));

        $wd = ScoringRule::query()->where('type', 'WD')->firstOrFail();

        $payload = ScoringRule::ordered()
            ->map(fn (ScoringRule $rule) => [
                'id' => $rule->id,
                'points' => $rule->type === 'WD' ? 12 : $rule->points,
            ])
            ->values()
            ->all();

        $this->actingAs($admin)
            ->put(route('settings.scoring-rules.update'), [
                'rules' => $payload,
            ])
            ->assertRedirect(route('settings.scoring-rules.index'));

        $this->assertSame(12, (int) $wd->fresh()->points);
    }

    public function test_member_cannot_open_scoring_rules(): void
    {
        $memberRoleId = Role::query()->where('slug', 'user')->value('id');
        $member = User::factory()->create([
            'role_id' => $memberRoleId,
        ]);

        $this->actingAs($member)
            ->get(route('settings.scoring-rules.index'))
            ->assertForbidden();
    }

    private function adminUser(): User
    {
        $adminRoleId = Role::query()->where('slug', 'admin')->value('id');

        return User::factory()->create([
            'role_id' => $adminRoleId,
        ]);
    }
}
