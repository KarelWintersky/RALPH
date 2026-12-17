<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Redis\KeyService;
use App\Redis\RedisManager;
use App\Support\Formatter;
use App\Support\Url;

final class IndexController extends BaseController
{
    public function index(): void
    {
        $request = $this->request($_GET);
        $s = $request('s')->raw();
        $d = $request('d')->raw();
        $filter = $request('filter')->raw();

        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex(is_string($s) ? $s : null);
        $servers = $manager->servers();

        $serverConfig = $manager->serverConfig(
            $serverIndex,
            is_string($d) ? $d : null,
            is_string($filter) ? $filter : null
        );

        $connection = $manager->connect($serverConfig);
        $keyService = new KeyService($connection);

        $maxKeyLen = (int)$this->app->getConfig('maxkeylen', 100);
        $showEmpty = (bool)$this->app->getConfig('showEmptyNamespaceAsKey', false);
        $tree = $keyService->tree($maxKeyLen, $showEmpty);

        $serverOptions = [];
        foreach ($servers as $i => $server) {
            $label = isset($server['name']) && $server['name'] !== ''
                ? (string)$server['name']
                : (string)($server['host'] ?? '') . ':' . (string)($server['port'] ?? 6379);
            $serverOptions[] = [
                'value' => $i,
                'selected' => $i === $serverIndex,
                'label_html' => Formatter::html($label),
            ];
        }

        $databases = $this->resolveDatabases($connection, $serverConfig);
        $info = $connection->client()->info();
        $info = is_array($info) ? $info : [];
        $keyspace = is_array($info['Keyspace'] ?? null) ? $info['Keyspace'] : [];

        $hideEmpty = (bool)$serverConfig['hide'];
        $dbOptions = [];
        $len = strlen((string)max(0, $databases - 1));

        for ($db = 0; $db < $databases; ++$db) {
            $dbHasData = array_key_exists("db{$db}", $keyspace);
            if (!$dbHasData && $hideEmpty) {
                continue;
            }

            $label = sprintf("database %'.-{$len}d", $db);
            if ($dbHasData) {
                $label = sprintf('%s (%d)', $label, (int)($keyspace["db{$db}"]['keys'] ?? 0));
            }
            $labelHtml = str_replace('.', '&nbsp;&nbsp;', Formatter::html($label));

            $dbOptions[] = [
                'value' => $db,
                'selected' => $db === (int)$serverConfig['db'],
                'label_html' => $labelHtml,
            ];
        }

        $charset = $serverConfig['charset'] !== false ? (string)$serverConfig['charset'] : null;
        $serverName = (string)($serverConfig['name'] ?? ($serverConfig['host'] ?? 'RALPH'));

        $iframeParams = [
            's' => $serverIndex,
            'd' => (int)$serverConfig['db'],
        ];
        $frame = $request('frame')->asString();
        $allowedFrames = ['view', 'edit', 'info', 'export', 'import', 'overview', 'rename', 'ttl'];
        if (in_array($frame, $allowedFrames, true)) {
            foreach (['key', 'type', 'hkey', 'index', 'value', 'score', 'page', 'ttl', 'raw'] as $param) {
                $value = $request($param)->raw();
                if ($value !== null && $value !== '') {
                    $iframeParams[$param] = is_scalar($value) ? (string)$value : '';
                }
            }
            $iframeUrl = Url::route('/' . $frame, $iframeParams);
        } else {
            $iframeUrl = Url::route('/overview', $iframeParams);
        }

        $this->renderPage('pages/index.tpl', [
            'page_title' => $serverName . ' - ' . $this->app->getConfig('app.name', 'RALPH'),
            'server_index' => $serverIndex,
            'server_db' => (int)$serverConfig['db'],
            'server_name_html' => Formatter::html($serverName, $charset),
            'server_filter_html' => Formatter::html((string)$serverConfig['filter'], $charset),
            'server_options' => $serverOptions,
            'db_options' => $dbOptions,
            'databases' => $databases,
            'tree_items' => $tree['items'],
            'keys_count' => $tree['count'],
            'scan_reached' => $tree['reached_limit'],
            'iframe_url' => $iframeUrl,
            'can_flush' => $connection->canFlush(),
            'is_logged_in' => $this->isLoggedIn(),
            'add_url' => Url::route('/edit', ['s' => $serverIndex, 'd' => (int)$serverConfig['db']]),
            'overview_url' => Url::route('/overview', ['s' => $serverIndex, 'd' => (int)$serverConfig['db']]),
            'info_url' => Url::route('/info', ['s' => $serverIndex, 'd' => (int)$serverConfig['db']]),
            'export_url' => Url::route('/export', ['s' => $serverIndex, 'd' => (int)$serverConfig['db']]),
            'import_url' => Url::route('/import', ['s' => $serverIndex, 'd' => (int)$serverConfig['db']]),
            'flush_url' => Url::route('/flush', ['s' => $serverIndex, 'd' => (int)$serverConfig['db']]),
            'batch_delete_url' => Url::route('/delete', [
                's' => $serverIndex,
                'd' => (int)$serverConfig['db'],
                'batch_del' => 1,
            ]),
            'logout_url' => '/logout',
        ], ['index'], ['index', 'jquery-cookie']);
    }

    /**
     * @param array<string, mixed> $serverConfig
     */
    private function resolveDatabases(\App\Redis\RedisConnection $connection, array $serverConfig): int
    {
        if (isset($serverConfig['databases'])) {
            return max(1, (int)$serverConfig['databases']);
        }

        try {
            $result = $connection->client()->config('GET', 'databases');
            $databases = is_array($result) ? ($result['databases'] ?? 16) : 16;
            return max(1, (int)$databases);
        } catch (\Throwable) {
            return 16;
        }
    }

    private function isLoggedIn(): bool
    {
        if ((bool)$this->app->getConfig('auth.required', false)) {
            return true;
        }

        return !empty($_SESSION[\Arris\Auth\Auth::SESSION_USER_ID] ?? null);
    }
}
