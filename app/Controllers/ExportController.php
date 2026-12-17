<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Redis\RedisConnection;
use App\Redis\RedisManager;
use App\Support\Formatter;
use App\Support\Url;
use Arris\Request;
use Predis\Client;

final class ExportController extends BaseController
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

        $hasKey = array_key_exists('key', $_GET);
        $key = $hasKey ? (string)$_GET['key'] : '';

        if ($hasKey) {
            $connection->requireKeyInServerFilter($key);
        }

        $actionParams = [
            's' => $connection->id(),
            'd' => $connection->db(),
        ];
        if ($hasKey) {
            $actionParams['key'] = $key;
        }
        $filter = $get('filter')->raw();
        if (is_string($filter) && $filter !== '') {
            $actionParams['filter'] = $filter;
        }

        $type = (string)$get('type')->raw();
        if ($type === '') {
            $type = 'redis';
        }

        $this->renderPage('pages/export.tpl', [
            'title' => 'Export',
            'page_title' => 'Export - ' . $this->app->getConfig('app.name', 'RALPH'),
            'action_url' => Url::route('/export', $actionParams),
            'has_key' => $hasKey,
            'key_html' => Formatter::html($key),
            'type' => $type === 'json' ? 'json' : 'redis',
        ], ['frame'], ['frame']);
    }

    public function export(): void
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

        $hasKey = array_key_exists('key', $_GET);
        $key = $hasKey ? (string)$_GET['key'] : '';

        if ($hasKey) {
            $connection->requireKeyInServerFilter($key);
        }

        $type = (string)$post('type')->raw();
        if ($type === '') {
            $type = 'redis';
        }
        $filter = trim((string)$post('filter')->raw());
        $transform = trim((string)$post('transform')->raw());

        $client = $connection->client();

        if ($type === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: inline; filename="export.js"');

            if ($hasKey) {
                echo json_encode($this->exportJson($client, $key));
                return;
            }

            $keys = $connection->filterKeys($client->keys((string)$connection->get('filter', '*')));
            $values = [];
            foreach ($keys as $candidate) {
                if ($filter !== '' && stripos($candidate, $filter) === false) {
                    continue;
                }
                $outputKey = ($filter !== '' && $transform !== '')
                    ? str_replace($filter, $transform, $candidate)
                    : $candidate;
                $values[$outputKey] = $this->exportJson($client, $candidate);
            }

            echo json_encode($values);
            return;
        }

        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: inline; filename="export.redis"');

        if ($hasKey) {
            echo $this->exportRedis($client, $key);
            return;
        }

        $keys = $connection->filterKeys($client->keys((string)$connection->get('filter', '*')));
        $output = '';
        foreach ($keys as $candidate) {
            if ($filter !== '' && stripos($candidate, $filter) === false) {
                continue;
            }
            $output .= $this->exportRedis($client, $candidate, $filter, $transform);
        }
        echo $output;
    }

    private function exportJson(Client $client, string $key): mixed
    {
        $type = (string)$client->type($key);

        return match ($type) {
            'string' => $client->get($key),
            'hash' => $client->hGetAll($key),
            'list' => (function () use ($client, $key) {
                $size = (int)$client->lLen($key);
                $value = [];
                for ($i = 0; $i < $size; ++$i) {
                    $value[] = $client->lIndex($key, $i);
                }
                return $value;
            })(),
            'set' => $client->sMembers($key),
            'zset' => $client->zRange($key, 0, -1),
            default => null,
        };
    }

    private function exportRedis(Client $client, string $key, string $filter = '', string $transform = ''): string
    {
        $type = (string)$client->type($key);
        $outputKey = ($filter !== '' && $transform !== '')
            ? str_replace($filter, $transform, $key)
            : $key;

        $output = '';

        if ($type === 'string') {
            $output .= 'SET "' . addslashes($outputKey) . '" "' . addslashes((string)$client->get($key)) . "\"\n";
        } elseif ($type === 'hash') {
            $values = $client->hGetAll($key);
            $values = is_array($values) ? $values : [];
            foreach ($values as $k => $v) {
                $output .= 'HSET "' . addslashes($outputKey) . '" "' . addslashes((string)$k) . '" "' . addslashes((string)$v) . "\"\n";
            }
        } elseif ($type === 'list') {
            $size = (int)$client->lLen($key);
            for ($i = 0; $i < $size; ++$i) {
                $output .= 'RPUSH "' . addslashes($outputKey) . '" "' . addslashes((string)$client->lIndex($key, $i)) . "\"\n";
            }
        } elseif ($type === 'set') {
            $values = $client->sMembers($key);
            $values = is_array($values) ? $values : [];
            foreach ($values as $v) {
                $output .= 'SADD "' . addslashes($outputKey) . '" "' . addslashes((string)$v) . "\"\n";
            }
        } elseif ($type === 'zset') {
            $values = $client->zRange($key, 0, -1);
            $values = is_array($values) ? $values : [];
            foreach ($values as $v) {
                $score = $client->zScore($key, $v);
                $output .= 'ZADD "' . addslashes($outputKey) . '" ' . $score . ' "' . addslashes((string)$v) . "\"\n";
            }
        }

        return $output;
    }
}
