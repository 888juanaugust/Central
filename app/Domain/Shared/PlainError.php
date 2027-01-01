<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use App\Models\User;
use DomainException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * What a screen says about an exception it caught. Our own refusals carry a
 * sentence written for the person and keep it. A RuntimeException is also what
 * the database and many libraries throw, with a text written for a developer:
 * those read as a plain sentence, and the exception itself goes to the log.
 */
final class PlainError
{
    /** PostgreSQL's string_data_right_truncation and numeric_value_out_of_range. */
    private const TOO_LONG = '22001';

    private const TOO_LARGE = '22003';

    /** The text to show; anything but a refusal is reported. */
    public static function text(Throwable $e): string
    {
        if (! self::isRefusal($e)) {
            report($e);
        }

        return self::sentence($e);
    }

    /** The text alone, for a caller that reports or rethrows the exception itself. */
    public static function sentence(Throwable $e): string
    {
        if (self::isRefusal($e)) {
            return $e->getMessage();
        }

        return match ($e instanceof PDOException ? (string) ($e->errorInfo[0] ?? $e->getCode()) : null) {
            self::TOO_LONG => __('A value is longer than its field allows.'),
            self::TOO_LARGE => __('A number is larger than its field allows.'),
            default => self::isStaffOrNobody()
                ? __('Something went wrong in the system. Try again in a moment. If it happens again, tell the administrator.')
                : __('Something went wrong in the system. Try again in a moment. If it happens again, let us know.'),
        };
    }

    /** Whether our own code threw it to say no: an exception of the app or one of PHP's plain ones, not made in a library. */
    public static function isRefusal(Throwable $e): bool
    {
        if ($e instanceof ValidationException) {
            return true;
        }

        return (in_array($e::class, [RuntimeException::class, DomainException::class, InvalidArgumentException::class], true) || str_starts_with($e::class, 'App\\'))
            && ! str_contains(strtr($e->getFile(), '\\', '/'), '/vendor/');
    }

    /** A schedule or a queued job has nobody signed in; its text is read by staff. */
    private static function isStaffOrNobody(): bool
    {
        $user = auth()->user();

        return $user === null || $user instanceof User;
    }
}
