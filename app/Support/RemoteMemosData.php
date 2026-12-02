<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

class RemoteMemosData
{
    /**
     * @return list<string>
     */
    public static function urls(): array
    {
        $raw = (string) config('bluinq.memosdata_remote_url');
        $parts = preg_split('/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $urls = [];

        foreach ($parts as $part) {
            $url = self::normalizeUrl((string) $part);
            if ($url !== null) {
                $urls[$url] = $url;
            }
        }

        return array_values($urls);
    }

    public static function secret(): string
    {
        return trim((string) config('bluinq.memosdata_secret'));
    }

    public static function configured(): bool
    {
        return self::urls() !== [] && self::secret() !== '';
    }

    /**
     * @return list<array{host: string, url: string}>
     */
    public static function targets(): array
    {
        $targets = [];

        foreach (self::urls() as $url) {
            $targets[] = [
                'host' => self::labelForUrl($url),
                'url' => $url,
            ];
        }

        return $targets;
    }

    /**
     * @return list<array{host: string, active: ?bool, reachable: bool, linked: bool, http_status: ?int}>
     */
    public static function statuses(): array
    {
        $targets = self::targets();
        if ($targets === [] || self::secret() === '') {
            return array_map(fn (array $target): array => [
                'host' => $target['host'],
                'active' => null,
                'reachable' => false,
                'linked' => false,
                'http_status' => null,
            ], $targets);
        }

        $responses = Http::pool(function (Pool $pool) use ($targets): void {
            foreach ($targets as $target) {
                $pool->as($target['host'])
                    ->timeout(4)
                    ->connectTimeout(3)
                    ->acceptJson()
                    ->withHeaders([
                        'X-Bluinq-Memosdata-Token' => self::secret(),
                    ])
                    ->get($target['url']);
            }
        });

        return array_map(function (array $target) use ($responses): array {
            $response = $responses[$target['host']] ?? null;
            $linked = $response instanceof Response && $response->successful();

            return [
                'host' => $target['host'],
                'active' => $linked ? (bool) $response->json('active') : null,
                'reachable' => $linked,
                'linked' => $linked,
                'http_status' => $response instanceof Response ? $response->status() : null,
            ];
        }, $targets);
    }

    /**
     * Send the same on/off state to every other site.
     *
     * @return array{ok: bool, skipped: bool, message: string}
     */
    public static function pushAll(bool $active): array
    {
        $ownHost = self::ownHost();
        $targets = array_values(array_filter(
            self::targets(),
            fn (array $target): bool => strcasecmp($target['host'], $ownHost) !== 0,
        ));

        if ($targets === []) {
            return [
                'ok' => true,
                'skipped' => true,
                'message' => '',
            ];
        }

        if (self::secret() === '') {
            return [
                'ok' => false,
                'skipped' => false,
                'message' => 'MEMOSDATA_SECRET is empty.',
            ];
        }

        $failures = [];
        foreach ($targets as $target) {
            $failure = self::pushOne($target['url'], $active);
            if ($failure !== null) {
                $failures[] = $failure;
            }
        }

        if ($failures !== []) {
            return [
                'ok' => false,
                'skipped' => false,
                'message' => implode(' ', $failures),
            ];
        }

        return [
            'ok' => true,
            'skipped' => false,
            'message' => self::joinHosts(array_column($targets, 'host')),
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function pushHost(string $host, bool $active): array
    {
        $target = null;
        foreach (self::targets() as $candidate) {
            if (strcasecmp($candidate['host'], $host) === 0) {
                $target = $candidate;
                break;
            }
        }

        if ($target === null) {
            return [
                'ok' => false,
                'message' => 'That site is not in MEMOSDATA_REMOTE_URL.',
            ];
        }

        if (self::secret() === '') {
            return [
                'ok' => false,
                'message' => 'MEMOSDATA_SECRET is empty.',
            ];
        }

        $failure = self::pushOne($target['url'], $active);
        if ($failure !== null) {
            return [
                'ok' => false,
                'message' => $failure,
            ];
        }

        return [
            'ok' => true,
            'message' => $active
                ? $target['host'].' is locked.'
                : $target['host'].' is open again.',
        ];
    }

    /**
     * Download another site's SQL dump into a temp file.
     *
     * @return array{ok: true, path: string, filename: string}|array{ok: false, message: string}
     */
    public static function pullDatabase(string $host): array
    {
        $target = null;
        foreach (self::targets() as $candidate) {
            if (strcasecmp($candidate['host'], $host) === 0) {
                $target = $candidate;
                break;
            }
        }

        if ($target === null) {
            return [
                'ok' => false,
                'message' => 'That site is not in MEMOSDATA_REMOTE_URL.',
            ];
        }

        if (self::secret() === '') {
            return [
                'ok' => false,
                'message' => 'MEMOSDATA_SECRET is empty.',
            ];
        }

        $path = storage_path('app/tmp/'.$host.'-'.now()->format('Ymd-His').'.sql');
        File::ensureDirectoryExists(dirname($path));

        try {
            $response = Http::timeout(300)
                ->connectTimeout(10)
                ->withHeaders([
                    'X-Bluinq-Memosdata-Token' => self::secret(),
                ])
                ->sink($path)
                ->get($target['url'].'/database');
        } catch (ConnectionException $exception) {
            File::delete($path);
            logger()->warning('Remote database download could not reach a site', [
                'host' => $target['host'],
                'error' => $exception->getMessage(),
            ]);

            return [
                'ok' => false,
                'message' => 'Could not reach '.$target['host'].'.',
            ];
        }

        if (! $response->successful() || ! is_file($path)) {
            File::delete($path);
            logger()->warning('Remote database download was rejected', [
                'host' => $target['host'],
                'status' => $response->status(),
            ]);

            return [
                'ok' => false,
                'message' => $target['host'].' rejected the download (HTTP '.$response->status().').',
            ];
        }

        return [
            'ok' => true,
            'path' => $path,
            'filename' => self::filenameFromResponse($response, $target['host']),
        ];
    }

    private static function pushOne(string $url, bool $active): ?string
    {
        $label = self::labelForUrl($url);

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->acceptJson()
                ->asJson()
                ->withHeaders([
                    'X-Bluinq-Memosdata-Token' => self::secret(),
                ])
                ->post($url, [
                    'active' => $active,
                ]);
        } catch (ConnectionException $exception) {
            logger()->warning('Remote memosdata could not reach a site', [
                'host' => $label,
                'error' => $exception->getMessage(),
            ]);

            return 'Could not reach '.$label.'.';
        }

        if (! $response->successful()) {
            logger()->warning('Remote memosdata was rejected', [
                'host' => $label,
                'status' => $response->status(),
            ]);

            return $label.' rejected the memosdata (HTTP '.$response->status().').';
        }

        return null;
    }

    private static function ownHost(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) ? strtolower($host) : '';
    }

    /**
     * @param  list<string>  $hosts
     */
    private static function joinHosts(array $hosts): string
    {
        $count = count($hosts);
        if ($count === 0) {
            return '';
        }

        if ($count === 1) {
            return $hosts[0];
        }

        if ($count === 2) {
            return $hosts[0].' and '.$hosts[1];
        }

        $last = array_pop($hosts);

        return implode(', ', $hosts).', and '.$last;
    }

    private static function filenameFromResponse(Response $response, string $host): string
    {
        $header = (string) $response->header('Content-Disposition');
        if (preg_match('/filename="?([^";]+)"?/i', $header, $matches) === 1) {
            $name = basename(str_replace('\\', '/', $matches[1]));
            if (preg_match('/^[\w.\-]+\.sql$/', $name) === 1) {
                return $name;
            }
        }

        return $host.'-'.now()->format('Ymd-His').'.sql';
    }

    private static function labelForUrl(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : $url;
    }

    private static function normalizeUrl(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (! str_contains($value, '://')) {
            $value = 'https://'.$value;
        }

        $parts = parse_url($value);
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $scheme = $parts['scheme'] ?? 'https';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.$parts['host'].$port.'/api/memosdata';
    }
}
