<?php

namespace App\Http\Middleware;

use App\Support\KillSwitch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceKillSwitch
{
    /** @var list<string> */
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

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

        if ($this->isExempt($request)) {
            return $next($request);
        }

        // Locked users may browse with GET, but must not change any data.
        if (! in_array(strtoupper($request->method()), self::SAFE_METHODS, true)) {
            return $this->deny($request);
        }

        // Method spoofing on forms (POST + _method=PATCH) is already a write method.
        // Also reject if a GET somehow carries an intended write verb.
        $spoofed = strtoupper((string) $request->input('_method', ''));
        if ($spoofed !== '' && ! in_array($spoofed, self::SAFE_METHODS, true)) {
            return $this->deny($request);
        }

        return $next($request);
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

    private function isExempt(Request $request): bool
    {
        if ($request->routeIs(
            'login',
            'login.store',
            'logout',
            'password.request',
            'password.email',
            'password.reset',
            'password.store',
            'app.brand-logo',
            'session.ping',
        )) {
            return true;
        }

        if ($request->is('up')) {
            return true;
        }

        return false;
    }
}
