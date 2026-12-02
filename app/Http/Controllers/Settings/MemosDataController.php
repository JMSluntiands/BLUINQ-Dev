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

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        $active = $request->boolean('active');
        $remote = RemoteMemosData::pushAll($active);
        $redirect = redirect()->route('settings.memosdata.index');

        if ($remote['skipped']) {
            return $redirect->withErrors([
                'remote_memosdata' => 'No sites are listed in MEMOSDATA_REMOTE_URL.',
            ]);
        }

        if (! $remote['ok']) {
            return $redirect->withErrors([
                'remote_memosdata' => $remote['message'],
            ]);
        }

        return $redirect->with(
            'status',
            $active ? 'Bluinq.net is locked.' : 'Bluinq.net is open again.',
        );
    }

    public function enable(Request $request): RedirectResponse
    {
        MemosData::enable($request->user()?->id);

        return redirect()
            ->route('settings.memosdata.index')
            ->with('status', 'This site is locked. Add item is blocked here.');
    }

    public function disable(Request $request): RedirectResponse
    {
        MemosData::disable();

        return redirect()
            ->route('settings.memosdata.index')
            ->with('status', 'This site is open. Add item is available here.');
    }

    public function updateSite(Request $request, string $host): RedirectResponse
    {
        $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        $active = $request->boolean('active');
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

        $ownHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (is_string($ownHost) && strcasecmp($ownHost, $host) === 0) {
            if ($active) {
                MemosData::enable($request->user()?->id);
            } else {
                MemosData::disable();
            }

            return redirect()
                ->route('settings.memosdata.index')
                ->with('status', $active ? $host.' is locked.' : $host.' is open again.');
        }

        $remote = RemoteMemosData::pushHost($host, $active);
        $redirect = redirect()->route('settings.memosdata.index');

        if (! $remote['ok']) {
            return $redirect->withErrors([
                'remote_memosdata' => $remote['message'],
            ]);
        }

        return $redirect->with('status', $remote['message']);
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

    public function downloadRemoteDatabase(string $host, DatabaseDumper $dumper): BinaryFileResponse|RedirectResponse|SymfonyResponse
    {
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
                    'database_download' => 'That site is not in MEMOSDATA_REMOTE_URL.',
                ]);
        }

        $ownHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (is_string($ownHost) && strcasecmp($ownHost, $host) === 0) {
            return $this->downloadDatabase($dumper);
        }

        $remote = RemoteMemosData::pullDatabase($host);
        if (! $remote['ok']) {
            return redirect()
                ->route('settings.memosdata.index')
                ->withErrors([
                    'database_download' => $remote['message'],
                ]);
        }

        return response()
            ->download($remote['path'], $remote['filename'], [
                'Content-Type' => 'application/sql',
            ])
            ->deleteFileAfterSend(true);
    }
}
