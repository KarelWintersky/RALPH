<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Redis\RedisManager;

final class SaveController extends BaseController
{
    public function save(): void
    {
        $request = $this->request($_GET);
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($request('s')->raw());
        $connection = $manager->connectionForRequest((string)$serverIndex, $request('d')->raw());

        $connection->client()->save();

        $this->renderPage('pages/save.tpl', [
            'title' => 'Save',
            'page_title' => 'Save - ' . $this->app->getConfig('app.name', 'RALPH'),
        ], ['frame'], ['frame']);
    }
}
