<?php
declare(strict_types=1);

namespace App\Http;

use App\App;
use App\Controllers\AuthController;
use App\Controllers\IndexController;
use App\Controllers\InfoController;
use App\Controllers\OverviewController;
use App\Controllers\SaveController;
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
                        AppRouter::get('/', [IndexController::class, 'index'], 'home');
                        AppRouter::get('/overview', [OverviewController::class, 'index'], 'overview');
                        AppRouter::get('/info', [InfoController::class, 'index'], 'info');
                        AppRouter::post('/info', [InfoController::class, 'reset'], 'info.reset');
                        AppRouter::post('/save', [SaveController::class, 'save'], 'save');
                    }
                );
            }
        );
    }
}
