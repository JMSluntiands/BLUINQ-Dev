<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ScoringRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ScoringRuleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Settings/ScoringRules/Index', [
            'rules' => ScoringRule::ordered()
                ->map(fn (ScoringRule $rule) => [
                    'id' => $rule->id,
                    'type' => $rule->type,
                    'points' => $rule->points,
                    'sort_order' => $rule->sort_order,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'rules' => ['required', 'array', 'min:1'],
            'rules.*.id' => ['required', 'integer', Rule::exists('scoring_rules', 'id')],
            'rules.*.points' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);

        foreach ($validated['rules'] as $row) {
            ScoringRule::query()
                ->whereKey($row['id'])
                ->update(['points' => (int) $row['points']]);
        }

        return redirect()
            ->route('settings.scoring-rules.index')
            ->with('status', 'scoring-rules-updated');
    }
}
