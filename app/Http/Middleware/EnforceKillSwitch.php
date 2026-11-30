<?php

namespace App\Http\Middleware;

use App\Support\KillSwitch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceKillSwitch
{
    /**
     * Block creating/adding jobs: Masterlist encode + APM/DPM Add item.
     *
     * @var list<string>
     */
    private const BLOCKED_ROUTES = [
        'job.masterlist.create',
        'job.masterlist.store',
        'job.masterlist.duplicate',
        'job.board.add',
        'job.board.add.quick',
        'job.board.add.review',
        'job.board.add.confirm',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! KillSwitch::active()) {
            return $next($request);
        }

        $user = $request->user();
        if ($user !== null) {
            $user->loadMissing('role');
        }

        if ($user?->isSuperAdmin()) {
            return $next($request);
        }

        if (! $request->routeIs(...self::BLOCKED_ROUTES)) {
            return $next($request);
        }

        return $this->deny($request);
    }

    private function deny(Request $request): Response
    {
        $message = 'Please contact admin to activate.';

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], Response::HTTP_FORBIDDEN);
        }

        if ($request->header('X-Inertia')) {
            return back()
                ->withErrors(['kill_switch' => $message])
                ->setStatusCode(Response::HTTP_SEE_OTHER);
        }

        return back()->withErrors(['kill_switch' => $message]);
    }
}
