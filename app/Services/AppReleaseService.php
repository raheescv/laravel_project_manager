<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/**
 * Finds the newest mobile-app APK published on this server.
 *
 * There is no table: releases are files copied into one dedicated folder (the
 * `app_releases` disk, APP_RELEASES_PATH), named the way build_apk.sh names them —
 * `{name}-{version}.apk`, or `{name}-{version}-{variant}.apk` for a device
 * build such as `orga-1.4.0-sunmi.apk`. The highest version wins, so
 * publishing a release is just copying the next file in.
 */
class AppReleaseService
{
    public const DISK = 'app_releases';

    public const MIME_TYPE = 'application/vnd.android.package-archive';

    private const FILE_PATTERN = '/^(?<name>.+?)-(?<version>\d+(?:\.\d+){1,3})(?:-(?<variant>[a-z0-9]+))?\.apk$/i';

    /**
     * @return array{file_name: string, path: string, version: string, variant: ?string, size: int, sha256: string, released_at: int}|null
     */
    public function latest(?string $variant = null): ?array
    {
        $variant = $this->normaliseVariant($variant);
        $latest = null;

        foreach ($this->disk()->files() as $path) {
            $release = $this->parse($path);
            if (! $release || $release['variant'] !== $variant) {
                continue;
            }
            if (! $latest || $this->isNewer($release, $latest)) {
                $latest = $release;
            }
        }

        if (! $latest) {
            return null;
        }

        $latest['size'] = $this->disk()->size($latest['path']);
        $latest['sha256'] = $this->checksum($latest['path'], $latest['size'], $latest['released_at']);

        return $latest;
    }

    public function disk(): FilesystemAdapter
    {
        return Storage::disk(self::DISK);
    }

    /**
     * The default Android build is asked for as no variant, "android" or "default".
     */
    private function normaliseVariant(?string $variant): ?string
    {
        $variant = strtolower(trim((string) $variant));

        return in_array($variant, ['', 'android', 'default'], true) ? null : $variant;
    }

    /**
     * @return array{file_name: string, path: string, version: string, variant: ?string, released_at: int}|null
     */
    private function parse(string $path): ?array
    {
        $fileName = basename($path);
        if (! preg_match(self::FILE_PATTERN, $fileName, $matches)) {
            return null;
        }

        return [
            'file_name' => $fileName,
            'path' => $path,
            'version' => $matches['version'],
            'variant' => $this->normaliseVariant($matches['variant'] ?? null),
            'released_at' => $this->disk()->lastModified($path),
        ];
    }

    /**
     * @param  array{version: string, released_at: int}  $candidate
     * @param  array{version: string, released_at: int}  $current
     */
    private function isNewer(array $candidate, array $current): bool
    {
        $comparison = version_compare($candidate['version'], $current['version']);

        return $comparison > 0 || ($comparison === 0 && $candidate['released_at'] > $current['released_at']);
    }

    /**
     * Hashing a 100 MB APK on every update check is wasteful, so the checksum is
     * kept until the file itself changes (a re-copy changes its size or mtime).
     */
    private function checksum(string $path, int $size, int $modifiedAt): string
    {
        return cache()->rememberForever(
            'app_release_sha256:'.md5("{$path}|{$size}|{$modifiedAt}"),
            fn (): string => (string) hash_file('sha256', $this->disk()->path($path)),
        );
    }
}
