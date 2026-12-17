<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\BadRequestException;
use App\Redis\RedisManager;
use App\Support\Url;
use Arris\Request;

final class TtlController extends BaseController
{
    public function showForm(): void
    {
        $get = Request::import($_GET);
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($get('s')->raw());
        $server = $manager->serverConfig($serverIndex, $get('d')->raw(), $get('filter')->raw());

        $this->renderForm(
            $serverIndex,
            (int)$server['db'],
            $get('filter')->raw(),
            (string)($get('key')->raw() ?? ''),
            $get('ttl')->raw(),
            ''
        );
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

        $key = $post('key')->asString();
        $ttlRaw = $post('ttl')->raw();

        if (!is_numeric($ttlRaw)) {
            throw new BadRequestException('TTL must be a number');
        }

        $connection->requireKeyInServerFilter($key);
        $ttl = (int)$ttlRaw;
        $client = $connection->client();

        if ($ttl === -1) {
            $client->persist($key);
        } else {
            $client->expire($key, $ttl);
        }

        $this->redirect(Url::route('/view', [
            's' => $connection->id(),
            'd' => $connection->db(),
            'key' => $key,
        ]));
    }

    private function renderForm(
        int $serverIndex,
        int $db,
        mixed $filter,
        string $key,
        mixed $ttl,
        string $error
    ): void {
        $actionParams = ['s' => $serverIndex, 'd' => $db];
        if (is_string($filter) && $filter !== '') {
            $actionParams['filter'] = $filter;
        }

        $this->renderPage('pages/ttl.tpl', [
            'title' => 'Edit TTL',
            'page_title' => 'Edit TTL - ' . $this->app->getConfig('app.name', 'RALPH'),
            'action_url' => Url::route('/ttl', $actionParams),
            'key_html' => \App\Support\Formatter::html($key),
            'ttl_value' => is_scalar($ttl) ? (string)$ttl : '',
            'error' => $error,
        ], ['frame'], ['frame']);
    }
}
