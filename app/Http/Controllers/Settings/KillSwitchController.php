<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\DatabaseDumper;
use App\Support\KillSwitch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class KillSwitchController extends Controller
{
    public function index(): Response
    {
        $meta = KillSwitch::meta();

        return Inertia::render('Settings/KillSwitch/Index', [
            'active' => KillSwitch::active(),
            'enabled_at' => $meta['enabled_at'],
            'database' => (string) config('database.connections.'.config('database.default').'.database'),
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

    public function downloadDatabase(DatabaseDumper $dumper): BinaryFileResponse|RedirectResponse|SymfonyResponse
    {
        try {
            $path = $dumper->dumpToFile();
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()
                ->route('settings.kill-switch.index')
                ->withErrors([
                    'database_download' => $exception->getMessage(),
                ]);
        }

        $database = (string) config('database.connections.'.config('database.default').'.database', 'database');
        $filename = $database.'-'.now()->format('Ymd-His').'.sql';

        return response()
            ->download($path, $filename, [
                'Content-Type' => 'application/sql',
            ])
            ->deleteFileAfterSend(true);
    }
}
