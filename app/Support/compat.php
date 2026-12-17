<?php
declare(strict_types=1);

/*
 * Compatibility shim for the vendored Monolog inside karelwintersky/arris.logger 2.2.1.
 * Its Logger.php and PsrLogMessageProcessor.php import `use function Monolog\strtr`
 * (and the latter `Monolog\Processor\strtr`), so logging via AppLogger fails with
 * "Call to undefined function Monolog\strtr()" until the package is fixed.
 */

namespace Monolog {
    if (!function_exists(__NAMESPACE__ . '\\strtr')) {
        function strtr(string $string, string|array $from, ?string $to = null): string
        {
            return $to === null ? \strtr($string, $from) : \strtr($string, $from, $to);
        }
    }
}

namespace Monolog\Processor {
    if (!function_exists(__NAMESPACE__ . '\\strtr')) {
        function strtr(string $string, string|array $from, ?string $to = null): string
        {
            return $to === null ? \strtr($string, $from) : \strtr($string, $from, $to);
        }
    }
}
