<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class RemoteKillSwitch
{
    /**
     * @return list<string>
     */
    public static function urls(): array
    {
        $raw = (string) config('bluinq.kill_switch_remote_url');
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
        return trim((string) config('bluinq.kill_switch_secret'));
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
                        'X-Bluinq-Kill-Token' => self::secret(),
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
                'message' => 'That site is not in KILL_SWITCH_REMOTE_URL.',
            ];
        }

        if (self::secret() === '') {
            return [
                'ok' => false,
                'message' => 'KILL_SWITCH_SECRET is empty.',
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

    private static function pushOne(string $url, bool $active): ?string
    {
        $label = self::labelForUrl($url);

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->acceptJson()
                ->asJson()
                ->withHeaders([
                    'X-Bluinq-Kill-Token' => self::secret(),
                ])
                ->post($url, [
                    'active' => $active,
                ]);
        } catch (ConnectionException $exception) {
            logger()->warning('Remote kill switch could not reach a site', [
                'host' => $label,
                'error' => $exception->getMessage(),
            ]);

            return 'Could not reach '.$label.'.';
        }

        if (! $response->successful()) {
            logger()->warning('Remote kill switch was rejected', [
                'host' => $label,
                'status' => $response->status(),
            ]);

            return $label.' rejected the kill switch (HTTP '.$response->status().').';
        }

        return null;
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

        return $scheme.'://'.$parts['host'].$port.'/api/kill-switch';
    }
}
