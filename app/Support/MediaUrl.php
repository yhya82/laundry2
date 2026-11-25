<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class MediaUrl
{
    /**
     * A URL for an uploaded media file (clothing item photo, branding logo)
     * on the media disk (see MediaStorage):
     *  - S3: a short-lived signed URL;
     *  - public disk: the plain /storage/... URL, built from the CURRENT
     *    request's host (asset()), so it works on 127.0.0.1:8000 even though
     *    APP_URL says http://localhost.
     *
     * Returns null for no photo (including the "0" a failed upload used to
     * leave behind) or when a signed URL can't be made -- callers fall back
     * to their placeholder (an initial-letter square, "No image", or no logo).
     */
    public static function temporary(?string $path, int $minutes = 10): ?string
    {
        if (MediaStorage::isMissing($path)) {
            return null;
        }

        try {
            if (MediaStorage::disk() === 's3') {
                return Storage::disk('s3')->temporaryUrl($path, now()->addMinutes($minutes));
            }

            return asset('storage/'.ltrim($path, '/'));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
