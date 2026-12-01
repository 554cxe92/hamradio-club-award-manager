<?php

namespace App\Support;

use Throwable;

/**
 * Decides which exception messages may be shown to the user.
 *
 * The app's own services report expected failures with a plain
 * `throw new \RuntimeException('…')` whose message is written for the user
 * ("LoTW configuration incomplete …", "Not eligible for …"). Everything else
 * (database errors such as PDOException/QueryException — which are
 * RuntimeException subclasses —, HTTP client errors, library errors) can
 * contain SQL, URLs, file paths or other internals: those are logged and
 * replaced by a generic text.
 */
final class UserFacingError
{
    public static function isUserFacing(Throwable $e): bool
    {
        return get_class($e) === \RuntimeException::class;
    }

    /**
     * The message to show for $e: its own message if the app wrote it for the
     * user, otherwise $fallback. Non-user-facing exceptions are reported (logged
     * with stack trace) unless $report is false (caller already logs them).
     */
    public static function message(Throwable $e, string $fallback, bool $report = true): string
    {
        if (self::isUserFacing($e)) {
            return $e->getMessage();
        }

        if ($report) {
            report($e);
        }

        return $fallback;
    }
}
