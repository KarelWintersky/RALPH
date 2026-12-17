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

        $key = $get('key')->raw();
        if ($key !== null) {
            $key = (string)$key;
            $connection->requireKeyInServerFilter($key);
            $type = (string)($get('type')->raw() ?? 'string');

            if ($type === 'string') {
                $client->del($key);
            } elseif ($type === 'hash' && $get('hkey')->raw() !== null) {
                $client->hDel($key, (string)$get('hkey')->raw());
            } elseif ($type === 'list' && $get('index')->raw() !== null) {
                $index = (int)$get('index')->raw();
                $marker = Formatter::randomString(69);
                $client->lSet($key, $index, $marker);
                $client->lRem($key, 1, $marker);
            } elseif ($type === 'set' && $get('value')->raw() !== null) {
                $value = (string)$get('value')->raw();
                $stored = $connection->encodeOrDecode('save', $key, $value);
                $client->sRem($key, (string)$stored);
            } elseif ($type === 'zset' && $get('value')->raw() !== null) {
                $value = (string)$get('value')->raw();
                $stored = $connection->encodeOrDecode('save', $key, $value);
                $client->zRem($key, (string)$stored);
            }

            $this->plainText(Url::route('/', $base + ['frame' => 'view', 'key' => $key]));
            return;
        }

        $tree = $get('tree')->raw();
        if ($tree !== null) {
            $tree = (string)$tree;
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

        if ($get('batch_del')->raw() !== null) {
            $post = Request::import($_POST);
            $selected = $post('selected_keys')->raw();
            if ($selected === null || $selected === '') {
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
