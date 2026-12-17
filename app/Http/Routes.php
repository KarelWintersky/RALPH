<?php
declare(strict_types=1);

use App\Controllers\HomeController;
use Arris\AppRouter;

AppRouter::get('/', [HomeController::class, 'index'], 'home');
