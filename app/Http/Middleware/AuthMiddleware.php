<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\App;

final class AuthMiddleware
{
    public static function handle(string $uri, mixed $routeInfo = null): void
    {
        $app = App::boot();

        if (!(bool)$app->getConfig('auth.required', false)) {
            return;
        }

        if ($app->authService()->auth()->check()) {
            return;
        }

        $return = (string)($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: /login?return=' . rawurlencode($return), true, 302);
        exit;
    }
}
