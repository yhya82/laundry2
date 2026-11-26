<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Stringable;
use Illuminate\Validation\NotPwnedVerifier;

/**
 * Laravel's breached-password check (Have I Been Pwned), unchanged in what
 * it decides -- it still lets a password through when the service can't be
 * reached, so changing a password never breaks without internet -- but it
 * now REMEMBERS whether the last lookup worked, so the Security Center can
 * say "Breach check skipped" instead of silently pretending it ran.
 */
class RecordingNotPwnedVerifier extends NotPwnedVerifier
{
    public const LAST_OK = 'security.breach_check.last_ok_at';

    public const LAST_FAILED = 'security.breach_check.last_failed_at';

    protected function search($hashPrefix)
    {
        try {
            $response = $this->factory->withHeaders(['Add-Padding' => true])
                ->timeout($this->timeout)
                ->get('https://api.pwnedpasswords.com/range/'.$hashPrefix);
        } catch (\Throwable $e) {
            report($e);
        }

        $ok = isset($response) && $response->successful();
        Cache::forever($ok ? self::LAST_OK : self::LAST_FAILED, now()->toIso8601String());

        return (new Stringable($ok ? $response->body() : ''))->trim()->explode("\n")
            ->filter(fn ($line) => str_contains($line, ':'));
    }

    /**
     * 'ok', 'skipped' (the last lookup couldn't reach the service) or
     * 'unknown' (no password has been checked yet).
     *
     * @return array{state: string, at: ?string}
     */
    public static function status(): array
    {
        $ok = Cache::get(self::LAST_OK);
        $failed = Cache::get(self::LAST_FAILED);

        return match (true) {
            $failed !== null && ($ok === null || $failed > $ok) => ['state' => 'skipped', 'at' => $failed],
            $ok !== null => ['state' => 'ok', 'at' => $ok],
            default => ['state' => 'unknown', 'at' => null],
        };
    }
}
