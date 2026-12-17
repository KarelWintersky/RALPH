<?php
declare(strict_types=1);

use App\App;
use App\Exceptions\HttpException;
use App\Exceptions\RedisConnectionException;
use App\Http\Routes;
use Arris\AppRouter;
use Arris\Exceptions\AppRouterMethodNotAllowedException;
use Arris\Exceptions\AppRouterNotFoundException;

$ralphRoot = dirname(__DIR__);
$ralphPhar = $ralphRoot . '/ralph.phar';

if (is_file($ralphPhar)) {
    require $ralphPhar;
} else {
    require $ralphRoot . '/vendor/autoload.php';
}

try {
    $app = App::boot();
    $app->startHttp();

    AppRouter::init(logger: $app->logger());
    Routes::register($app);
    AppRouter::dispatch();
} catch (Throwable $e) {
    $status = match (true) {
        $e instanceof HttpException => $e->statusCode(),
        $e instanceof RedisConnectionException => 503,
        $e instanceof AppRouterNotFoundException => 404,
        $e instanceof AppRouterMethodNotAllowedException => 405,
        default => 500,
    };

    if (isset($app) && $app instanceof App) {
        $app->renderError($e, $status);
    } else {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html><head><meta charset="utf-8"><title>Error</title></head><body><h1>Error</h1></body></html>';
    }
}
