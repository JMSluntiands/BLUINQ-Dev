<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\KillSwitch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KillSwitchController extends Controller
{
    public function index(): Response
    {
        $meta = KillSwitch::meta();

        return Inertia::render('Settings/KillSwitch/Index', [
            'active' => KillSwitch::active(),
            'enabled_at' => $meta['enabled_at'],
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        KillSwitch::enable($request->user()?->id);

        return redirect()
            ->route('settings.kill-switch.index')
            ->with('status', 'Kill switch is ON. Only Administrators can use the system.');
    }

    public function disable(): RedirectResponse
    {
        KillSwitch::disable();

        return redirect()
            ->route('settings.kill-switch.index')
            ->with('status', 'Kill switch is OFF. The system is open again.');
    }
}
