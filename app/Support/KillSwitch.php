<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

class KillSwitch
{
    public static function path(): string
    {
        return storage_path('framework/kill-switch');
    }

    public static function active(): bool
    {
        return File::exists(self::path());
    }

    public static function enable(?int $userId = null): void
    {
        File::ensureDirectoryExists(dirname(self::path()));
        File::put(self::path(), json_encode([
            'enabled_at' => now()->toIso8601String(),
            'enabled_by' => $userId,
        ], JSON_PRETTY_PRINT));
    }

    public static function disable(): void
    {
        if (File::exists(self::path())) {
            File::delete(self::path());
        }
    }

    /**
     * @return array{enabled_at: ?string, enabled_by: ?int}
     */
    public static function meta(): array
    {
        if (! self::active()) {
            return [
                'enabled_at' => null,
                'enabled_by' => null,
            ];
        }

        $raw = File::get(self::path());
        $decoded = json_decode($raw ?: '', true);

        if (! is_array($decoded)) {
            return [
                'enabled_at' => null,
                'enabled_by' => null,
            ];
        }

        return [
            'enabled_at' => isset($decoded['enabled_at']) ? (string) $decoded['enabled_at'] : null,
            'enabled_by' => isset($decoded['enabled_by']) ? (int) $decoded['enabled_by'] : null,
        ];
    }
}
