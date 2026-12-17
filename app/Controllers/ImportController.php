<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\BadRequestException;
use App\Redis\RedisManager;
use App\Support\Formatter;
use App\Support\Url;
use Arris\Request;
use Predis\Response\ServerException;

final class ImportController extends BaseController
{
    public function showForm(): void
    {
        $get = Request::import($_GET);
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($get('s')->raw());
        $connection = $manager->connectionForRequest(
            (string)$serverIndex,
            $get('d')->raw(),
            $get('filter')->raw()
        );

        $this->renderForm($connection, $get, '', '');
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

        $commandsRaw = (string)($post('commands')->raw() ?? '');
        $commands = str_getcsv(
            str_replace(["\r", "\n"], ['', ' '], $commandsRaw) . '    ',
            ' ',
            '"',
            '\\'
        );
        foreach ($commands as &$command) {
            $command = stripslashes((string)$command);
        }
        unset($command);

        $count = count($commands);

        // Authorize every target before the first Redis command.
        for ($i = 0; $i < $count; ++$i) {
            if ($commands[$i] === '') {
                continue;
            }

            $command = strtoupper($commands[$i]);
            switch ($command) {
                case 'HSET':
                case 'LSET':
                case 'ZADD':
                    $connection->requireKeyInServerFilter((string)($commands[$i + 1] ?? ''));
                    $i += 3;
                    break;

                case 'SET':
                case 'LPUSH':
                case 'RPUSH':
                case 'SADD':
                    $connection->requireKeyInServerFilter((string)($commands[$i + 1] ?? ''));
                    $i += 2;
                    break;
            }
        }

        $client = $connection->client();

        try {
            for ($i = 0; $i < $count; ++$i) {
                if ($commands[$i] === '') {
                    continue;
                }

                $command = strtoupper($commands[$i]);
                $k = (string)($commands[$i + 1] ?? '');

                switch ($command) {
                    case 'SET':
                        $client->set($k, (string)($commands[$i + 2] ?? ''));
                        $i += 2;
                        break;

                    case 'HSET':
                        $client->hSet($k, (string)($commands[$i + 2] ?? ''), (string)($commands[$i + 3] ?? ''));
                        $i += 3;
                        break;

                    case 'LPUSH':
                        $client->lPush($k, (string)($commands[$i + 2] ?? ''));
                        $i += 2;
                        break;

                    case 'RPUSH':
                        $client->rPush($k, (string)($commands[$i + 2] ?? ''));
                        $i += 2;
                        break;

                    case 'LSET':
                        $client->lSet($k, (int)($commands[$i + 2] ?? 0), (string)($commands[$i + 3] ?? ''));
                        $i += 3;
                        break;

                    case 'SADD':
                        $client->sAdd($k, (string)($commands[$i + 2] ?? ''));
                        $i += 2;
                        break;

                    case 'ZADD':
                        $client->zAdd($k, (string)($commands[$i + 2] ?? 0), (string)($commands[$i + 3] ?? ''));
                        $i += 3;
                        break;
                }
            }
        } catch (ServerException $e) {
            $this->renderForm($connection, $get, $commandsRaw, $e->getMessage());
            return;
        }

        $this->renderTopRedirect(Url::route('/', [
            's' => $connection->id(),
            'd' => $connection->db(),
            'frame' => 'overview',
        ]));
    }

    private function renderForm(\App\Redis\RedisConnection $connection, Request $get, string $commands, string $error): void
    {
        $actionParams = [
            's' => $connection->id(),
            'd' => $connection->db(),
        ];
        $filter = $get('filter')->raw();
        if (is_string($filter) && $filter !== '') {
            $actionParams['filter'] = $filter;
        }

        $this->renderPage('pages/import.tpl', [
            'title' => 'Import',
            'page_title' => 'Import - ' . $this->app->getConfig('app.name', 'RALPH'),
            'action_url' => Url::route('/import', $actionParams),
            'commands_html' => Formatter::html($commands),
            'error' => $error,
        ], ['frame'], ['frame']);
    }
}
