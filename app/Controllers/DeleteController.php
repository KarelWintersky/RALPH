<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\BadRequestException;
use App\Exceptions\ForbiddenException;
use App\Redis\RedisManager;
use App\Support\Formatter;
use App\Support\Url;
use Arris\Request;

final class DeleteController extends BaseController
{
    public function delete(): void
    {
        $get = Request::import($_GET);
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($get('s')->raw());
        $connection = $manager->connectionForRequest(
            (string)$serverIndex,
            $get('d')->raw(),
            $get('filter')->raw()
        );

        $id = $connection->id();
        $db = $connection->db();
        $filter = $get('filter')->raw();
        $base = ['s' => $id, 'd' => $db];
        if (is_string($filter) && $filter !== '') {
            $base['filter'] = $filter;
        }
        $client = $connection->client();

        if (array_key_exists('key', $_GET)) {
            $key = (string)$_GET['key'];
            $connection->requireKeyInServerFilter($key);
            $type = array_key_exists('type', $_GET) && $_GET['type'] !== ''
                ? (string)$_GET['type']
                : 'string';

            if ($type === 'string') {
                $client->del($key);
            } elseif ($type === 'hash' && array_key_exists('hkey', $_GET)) {
                $client->hDel($key, (string)$_GET['hkey']);
            } elseif ($type === 'list' && array_key_exists('index', $_GET)) {
                $index = (int)$_GET['index'];
                $marker = Formatter::randomString(69);
                $client->lSet($key, $index, $marker);
                $client->lRem($key, 1, $marker);
            } elseif ($type === 'set' && array_key_exists('value', $_GET)) {
                $value = (string)$_GET['value'];
                $stored = $connection->encodeOrDecode('save', $key, $value);
                $client->sRem($key, (string)$stored);
            } elseif ($type === 'zset' && array_key_exists('value', $_GET)) {
                $value = (string)$_GET['value'];
                $stored = $connection->encodeOrDecode('save', $key, $value);
                $client->zRem($key, (string)$stored);
            }

            $this->plainText(Url::route('/', $base + ['frame' => 'view', 'key' => $key]));
            return;
        }

        if (array_key_exists('tree', $_GET)) {
            $tree = (string)$_GET['tree'];
            if ($tree === '') {
                throw new BadRequestException('Empty tree selection.');
            }

            $candidateKeys = $client->keys($tree . '*');
            $candidateKeys = is_array($candidateKeys) ? $candidateKeys : [];
            $keys = $connection->filterKeys($candidateKeys);

            if ($candidateKeys !== [] && $keys === []) {
                throw new ForbiddenException('Tree is outside the configured filter for this server.');
            }

            foreach ($keys as $candidate) {
                $client->del($candidate);
            }

            $this->plainText(Url::route('/', $base + ['frame' => 'view']));
            return;
        }

        if (array_key_exists('batch_del', $_GET)) {
            $selected = $_POST['selected_keys'] ?? null;
            if (!is_string($selected) || $selected === '') {
                throw new BadRequestException('No keys to delete');
            }

            $keys = json_decode((string)$selected, true);
            if (!is_array($keys) || $keys === []) {
                throw new BadRequestException('Invalid key selection.');
            }

            foreach ($keys as $candidate) {
                if (!is_string($candidate)) {
                    throw new BadRequestException('Invalid key selection.');
                }
                $connection->requireKeyInServerFilter($candidate);
            }

            foreach ($keys as $candidate) {
                $client->del($candidate);
            }

            $first = (string)$keys[0];
            $this->plainText(Url::route('/', $base + ['frame' => 'view', 'key' => $first]));
            return;
        }

        $this->plainText('');
    }
}
