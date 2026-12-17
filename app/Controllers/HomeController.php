<?php
declare(strict_types=1);

namespace App\Controllers;

final class HomeController extends BaseController
{
    public function index(): void
    {
        $appName = (string)$this->app->getConfig('app.name', 'RALPH');

        $this->renderPage('pages/home.tpl', [
            'title' => $appName,
            'page_title' => $appName,
        ]);
    }
}
