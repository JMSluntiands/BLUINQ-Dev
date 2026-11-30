<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\DatabaseDumper;
use App\Support\MemosData;
use App\Support\RemoteMemosData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class MemosDataController extends Controller
{
    public function index(): Response
    {
        $meta = MemosData::meta();

        return Inertia::render('Settings/MemosData/Index', [
            'active' => MemosData::active(),
            'enabled_at' => $meta['enabled_at'],
            'database' => (string) config('database.connections.'.config('database.default').'.database'),
            'remotes' => RemoteMemosData::statuses(),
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
        foreach (RemoteMemosData::targets() as $target) {
            if (strcasecmp($target['host'], $host) === 0) {
                $known = true;
                break;
            }
        }

        if (! $known) {
            return redirect()
                ->route('settings.memosdata.index')
                ->withErrors([
                    'remote_memosdata' => 'That site is not in MEMOSDATA_REMOTE_URL.',
                ]);
        }

        return $this->syncEverywhere($request, $request->boolean('active'));
    }

    private function syncEverywhere(Request $request, bool $active): RedirectResponse
    {
        if ($active) {
            MemosData::enable($request->user()?->id);
        } else {
            MemosData::disable();
        }

        $remote = RemoteMemosData::pushAll($active);
        $redirect = redirect()->route('settings.memosdata.index');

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
                    'remote_memosdata' => $remote['message'],
                ]);
        }

        return $redirect->with(
            'status',
            $active
                ? 'Memosdata is ON on this site and on '.$remote['message'].'.'
                : 'Memosdata is OFF on this site and on '.$remote['message'].'.',
        );
    }

    public function downloadDatabase(DatabaseDumper $dumper): BinaryFileResponse|RedirectResponse|SymfonyResponse
    {
        try {
            $path = $dumper->dumpToFile();
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()
                ->route('settings.memosdata.index')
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
