<?php
declare(strict_types=1);

namespace App\Http;

use App\App;
use App\Controllers\AuthController;
use App\Controllers\HomeController;
use App\Http\Middleware\AuthMiddleware;
use App\Http\Middleware\CsrfMiddleware;
use Arris\AppRouter;

final class Routes
{
    public static function register(App $app): void
    {
        AppRouter::group(
            prefix: '',
            before: [CsrfMiddleware::class, 'handle'],
            callback: static function () use ($app): void {
                AppRouter::get('/login', [AuthController::class, 'showLogin'], 'login');
                AppRouter::post('/login', [AuthController::class, 'login']);
                AppRouter::post('/logout', [AuthController::class, 'logout']);

                AppRouter::group(
                    prefix: '',
                    before: [AuthMiddleware::class, 'handle'],
                    callback: static function (): void {
                        AppRouter::get('/', [HomeController::class, 'index'], 'home');
                    }
                );
            }
        );
    }
}
