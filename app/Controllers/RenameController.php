<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\BadRequestException;
use App\Redis\RedisManager;
use App\Support\Url;
use Arris\Request;

final class RenameController extends BaseController
{
    public function showForm(): void
    {
        $get = Request::import($_GET);
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($get('s')->raw());
        $server = $manager->serverConfig($serverIndex, $get('d')->raw(), $get('filter')->raw());
        $key = (string)($get('key')->raw() ?? '');

        $this->renderForm($serverIndex, (int)$server['db'], $get('filter')->raw(), $key, $key, '');
    }

    public function submit(): void
    {
        $get = Request::import($_GET);
        $post = Request::import($_POST);
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($get('s')->raw());
        $connection = $manager->connectionForRequest(
            (string)$serverIndex,
            $get('d')->raw(),
            $get('filter')->raw()
        );

        $old = $post('old')->asString();
        $new = $post('key')->trim()->asString();
        $maxKeyLen = (int)$this->app->getConfig('maxkeylen', 100);

        if (strlen($new) > $maxKeyLen) {
            throw new BadRequestException('ERROR: Your key is to long (max length is ' . $maxKeyLen . ')');
        }

        $connection->requireKeyInServerFilter($old);
        $connection->requireKeyInServerFilter($new);

        try {
            $connection->client()->rename($old, $new);
        } catch (\Throwable $e) {
            $this->renderForm(
                $serverIndex,
                $connection->db(),
                $get('filter')->raw(),
                $new,
                $old,
                $e->getMessage()
            );
            return;
        }

        $this->renderTopRedirect(Url::route('/', [
            's' => $connection->id(),
            'd' => $connection->db(),
            'frame' => 'view',
            'key' => $new,
        ]));
    }

    private function renderForm(
        int $serverIndex,
        int $db,
        mixed $filter,
        string $key,
        string $old,
        string $error
    ): void {
        $actionParams = ['s' => $serverIndex, 'd' => $db];
        if (is_string($filter) && $filter !== '') {
            $actionParams['filter'] = $filter;
        }

        $this->renderPage('pages/rename.tpl', [
            'title' => 'Edit Name',
            'page_title' => 'Edit Name - ' . $this->app->getConfig('app.name', 'RALPH'),
            'action_url' => Url::route('/rename', $actionParams),
            'key_html' => \App\Support\Formatter::html($key),
            'old_html' => \App\Support\Formatter::html($old),
            'error' => $error,
        ], ['frame'], ['frame']);
    }
}
