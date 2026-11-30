<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\MemosData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RemoteMemosDataController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $this->authorizeToken($request);

        return response()->json([
            'active' => MemosData::active(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $this->authorizeToken($request);

        $data = $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        if ($data['active']) {
            MemosData::enable(null);
        } else {
            MemosData::disable();
        }

        return response()->json([
            'active' => MemosData::active(),
        ]);
    }

    private function authorizeToken(Request $request): void
    {
        $secret = trim((string) config('bluinq.memosdata_secret'));
        if ($secret === '') {
            abort(404);
        }

        $given = (string) $request->header('X-Bluinq-Memosdata-Token', '');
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
