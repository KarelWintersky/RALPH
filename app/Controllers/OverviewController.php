<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\RedisConnectionException;
use App\Redis\RedisManager;
use App\Support\Formatter;
use App\Support\Url;

final class OverviewController extends BaseController
{
    public function index(): void
    {
        $manager = new RedisManager($this->app);
        $servers = $manager->servers();
        $viewServers = [];

        foreach ($servers as $i => $rawServer) {
            $name = (string)($rawServer['name'] ?? ($rawServer['host'] ?? ''));
            $entry = [
                'id' => $i,
                'name_html' => Formatter::html($name),
                'down' => true,
                'redis_version_html' => '',
                'keys' => 0,
                'memory' => '',
                'uptime' => '',
                'last_save_html' => 'never',
                'save_url' => Url::route('/save', ['s' => $i]),
            ];

            try {
                $server = $manager->serverConfig($i);
                $connection = $manager->connect($server);
                $info = $connection->client()->info();
                $info = is_array($info) ? $info : [];
                $size = (int)$connection->client()->dbSize();

                if (!isset($info['Server']) && isset($info['redis_version'])) {
                    $info['Server'] = [
                        'redis_version' => $info['redis_version'],
                        'uptime_in_seconds' => $info['uptime_in_seconds'] ?? 0,
                    ];
                }
                if (!isset($info['Memory']) && isset($info['used_memory'])) {
                    $info['Memory'] = ['used_memory' => $info['used_memory']];
                }

                $version = (string)($info['Server']['redis_version'] ?? '');
                $uptime = (int)($info['Server']['uptime_in_seconds'] ?? 0);
                $memory = (int)($info['Memory']['used_memory'] ?? 0);

                $lastSaveHtml = 'never';
                if (isset($info['Persistence']['rdb_last_save_time'])) {
                    $rdb = (int)$info['Persistence']['rdb_last_save_time'];
                    $diff = time() - $rdb;
                    if ($diff >= 0) {
                        $lastSaveHtml = Formatter::time($diff) . ' ago';
                    } else {
                        $lastSaveHtml = Formatter::time(-$diff) . ' in the future';
                    }
                }

                $entry['down'] = false;
                $entry['redis_version_html'] = Formatter::html($version);
                $entry['keys'] = $size;
                $entry['memory'] = Formatter::size($memory);
                $entry['uptime'] = Formatter::time($uptime);
                $entry['last_save_html'] = $lastSaveHtml;
            } catch (RedisConnectionException) {
                // Server Down is reported in the template.
            }

            $viewServers[] = $entry;
        }

        $this->renderPage('pages/overview.tpl', [
            'title' => 'Overview',
            'page_title' => 'Overview - ' . $this->app->getConfig('app.name', 'RALPH'),
            'servers' => $viewServers,
        ], ['frame'], ['frame']);
    }
}
