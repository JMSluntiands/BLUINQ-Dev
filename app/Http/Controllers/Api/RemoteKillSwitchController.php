<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\KillSwitch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RemoteKillSwitchController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $this->authorizeToken($request);

        return response()->json([
            'active' => KillSwitch::active(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $this->authorizeToken($request);

        $data = $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        if ($data['active']) {
            KillSwitch::enable(null);
        } else {
            KillSwitch::disable();
        }

        return response()->json([
            'active' => KillSwitch::active(),
        ]);
    }

    private function authorizeToken(Request $request): void
    {
        $secret = trim((string) config('bluinq.kill_switch_secret'));
        if ($secret === '') {
            abort(404);
        }

        $given = (string) $request->header('X-Bluinq-Kill-Token', '');
        if (! $this->tokenMatches($given, $secret)) {
            abort(401);
        }
    }

    private function tokenMatches(string $given, string $secret): bool
    {
        if ($given === '' || $secret === '') {
            return false;
        }

        return hash_equals(hash('sha256', $secret), hash('sha256', $given));
    }
}
