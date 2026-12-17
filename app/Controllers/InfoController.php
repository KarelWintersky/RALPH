<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Redis\RedisManager;
use App\Support\Formatter;
use App\Support\Url;

final class InfoController extends BaseController
{
    public function index(): void
    {
        $request = $this->request($_GET);
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($request('s')->raw());
        $connection = $manager->connectionForRequest(
            (string)$serverIndex,
            $request('d')->raw(),
            $request('filter')->raw()
        );

        $info = $connection->client()->info();
        $info = is_array($info) ? $info : [];

        $rows = [];
        $alt = false;
        foreach ($info as $key => $value) {
            if ($key === 'allocation_stats' && is_string($value)) {
                $value = str_replace(',', ",\n", $value);
            }

            $display = is_array($value) ? print_r($value, true) : (string)$value;

            $rows[] = [
                'key_html' => Formatter::html((string)$key),
                'value_html' => Formatter::html($display),
                'alt' => $alt,
            ];
            $alt = !$alt;
        }

        $this->renderPage('pages/info.tpl', [
            'title' => 'Info',
            'page_title' => 'Info - ' . $this->app->getConfig('app.name', 'RALPH'),
            'rows' => $rows,
            'reset_url' => Url::route('/info', [
                'reset' => 1,
                's' => $serverIndex,
                'd' => (int)$connection->db(),
            ]),
        ], ['frame'], ['frame']);
    }

    public function reset(): void
    {
        $request = $this->request($_GET);
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($request('s')->raw());
        $connection = $manager->connectionForRequest(
            (string)$serverIndex,
            $request('d')->raw(),
            $request('filter')->raw()
        );

        $connection->client()->config('resetstat');

        $this->redirect(Url::route('/info', [
            's' => $serverIndex,
            'd' => (int)$connection->db(),
        ]));
    }
}
