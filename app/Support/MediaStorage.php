<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Saving and deleting uploaded media (clothing item photos, the branding
 * logo) on the configured media disk -- S3 when a bucket is set up,
 * otherwise the public disk (config('filesystems.media_disk')).
 *
 * Storage's store() doesn't throw when a disk is broken (e.g. S3 with no
 * bucket): it returns false, which used to be saved as the path "0" and
 * silently lose the photo. store() here throws instead, so the person
 * uploading finds out.
 */
class MediaStorage
{
    public static function disk(): string
    {
        return (string) config('filesystems.media_disk', 'public');
    }

    /** A path that points at nothing: empty, or the "0" a failed store() used to leave behind. */
    public static function isMissing(?string $path): bool
    {
        return $path === null || $path === '' || $path === '0';
    }

    /**
     * @throws \RuntimeException when the file couldn't be saved
     */
    public static function store(UploadedFile $file, string $directory): string
    {
        try {
            $path = $file->store($directory, self::disk());
        } catch (\Throwable $e) {
            report($e);
            $path = false;
        }

        if (! $path) {
            throw new \RuntimeException('The photo couldn\'t be saved -- storage is unavailable right now. Nothing was changed; try again.');
        }

        return $path;
    }

    public static function delete(?string $path): void
    {
        if (self::isMissing($path)) {
            return;
        }

        try {
            Storage::disk(self::disk())->delete($path);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
