<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\DatabaseDumper;
use App\Support\KillSwitch;
use App\Support\RemoteKillSwitch;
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
            'remotes' => RemoteKillSwitch::statuses(),
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        return $this->syncEverywhere($request, true);
    }

    public function disable(Request $request): RedirectResponse
    {
        return $this->syncEverywhere($request, false);
    }

    public function updateSite(Request $request, string $host): RedirectResponse
    {
        $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        $known = false;
        foreach (RemoteKillSwitch::targets() as $target) {
            if (strcasecmp($target['host'], $host) === 0) {
                $known = true;
                break;
            }
        }

        if (! $known) {
            return redirect()
                ->route('settings.kill-switch.index')
                ->withErrors([
                    'remote_kill_switch' => 'That site is not in KILL_SWITCH_REMOTE_URL.',
                ]);
        }

        return $this->syncEverywhere($request, $request->boolean('active'));
    }

    private function syncEverywhere(Request $request, bool $active): RedirectResponse
    {
        if ($active) {
            KillSwitch::enable($request->user()?->id);
        } else {
            KillSwitch::disable();
        }

        $remote = RemoteKillSwitch::pushAll($active);
        $redirect = redirect()->route('settings.kill-switch.index');

        if ($remote['skipped']) {
            return $redirect->with(
                'status',
                $active
                    ? 'This site is locked. Add item is blocked here.'
                    : 'This site is open. Add item is available here.',
            );
        }

        if (! $remote['ok']) {
            return $redirect
                ->with(
                    'status',
                    $active
                        ? 'This site is locked, but not every site was updated.'
                        : 'This site is open, but not every site was updated.',
                )
                ->withErrors([
                    'remote_kill_switch' => $remote['message'],
                ]);
        }

        return $redirect->with(
            'status',
            $active
                ? 'Kill switch is ON on this site and on '.$remote['message'].'.'
                : 'Kill switch is OFF on this site and on '.$remote['message'].'.',
        );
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
