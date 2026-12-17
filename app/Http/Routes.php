<?php
declare(strict_types=1);

namespace App\Http;

use App\App;
use App\Controllers\AuthController;
use App\Controllers\DeleteController;
use App\Controllers\EditController;
use App\Controllers\ExportController;
use App\Controllers\FlushController;
use App\Controllers\ImportController;
use App\Controllers\IndexController;
use App\Controllers\InfoController;
use App\Controllers\OverviewController;
use App\Controllers\RenameController;
use App\Controllers\SaveController;
use App\Controllers\TtlController;
use App\Controllers\ViewController;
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
                        AppRouter::get('/view', [ViewController::class, 'index'], 'view');

                        AppRouter::get('/edit', [EditController::class, 'showForm'], 'edit');
                        AppRouter::post('/edit', [EditController::class, 'submit'], 'edit.submit');

                        AppRouter::post('/delete', [DeleteController::class, 'delete'], 'delete');

                        AppRouter::get('/rename', [RenameController::class, 'showForm'], 'rename');
                        AppRouter::post('/rename', [RenameController::class, 'submit'], 'rename.submit');

                        AppRouter::get('/ttl', [TtlController::class, 'showForm'], 'ttl');
                        AppRouter::post('/ttl', [TtlController::class, 'submit'], 'ttl.submit');

                        AppRouter::get('/import', [ImportController::class, 'showForm'], 'import');
                        AppRouter::post('/import', [ImportController::class, 'submit'], 'import.submit');

                        AppRouter::get('/export', [ExportController::class, 'showForm'], 'export');
                        AppRouter::post('/export', [ExportController::class, 'export'], 'export.download');

                        AppRouter::post('/flush', [FlushController::class, 'flush'], 'flush');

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
