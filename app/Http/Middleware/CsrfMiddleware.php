<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Security\Csrf;

final class CsrfMiddleware
{
    public static function handle(string $uri, mixed $routeInfo = null): void
    {
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'POST') {
            return;
        }

        $token = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        Csrf::requireValid(is_string($token) ? $token : null);
    }
}
