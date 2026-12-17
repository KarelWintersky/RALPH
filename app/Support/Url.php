<?php
declare(strict_types=1);

namespace App\Support;

final class Url
{
    /**
     * Build an internal URL with query parameters.
     */
    public static function route(string $path, array $params = []): string
    {
        $params = array_filter(
            $params,
            static fn(mixed $value): bool => $value !== null && $value !== ''
        );

        if ($params === []) {
            return $path;
        }

        return $path . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}
