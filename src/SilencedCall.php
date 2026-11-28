<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

/**
 * Calls a function with PHP warnings and notices silenced, so that failures
 * surface as a ResponseException.
 */
trait SilencedCall
{
    /**
     * Calls a function with PHP warnings and notices silenced, so that no
     * error handler turns one into an exception other than a
     * ResponseException. Returns the call's result and the first message
     * silenced, for the caller to add to its own exception.
     *
     * Unlike the `@` operator or error_reporting(0), this keeps the
     * message from any error handler at all, including one that ignores
     * error_reporting().
     *
     * @template T
     * @param callable() : T $call
     * @return array{T, ?string}
     */
    protected function silencedCall(callable $call) : array
    {
        $error = null;

        set_error_handler(
            function (
                int $errno,
                string $errstr,
            ) use (&$error) : bool {
                $error ??= $errstr;

                return true;
            },
        );

        try {
            return [$call(), $error];
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Returns the end of an exception message: the silenced message, if
     * any, or a period.
     */
    protected function reason(?string $error) : string
    {
        return $error === null ? '.' : "; {$error}";
    }
}
