<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Redis\RedisConnection;
use App\Redis\RedisManager;
use App\Support\Formatter;
use App\Support\Url;
use Predis\Response\ServerException;

final class ViewController extends BaseController
{
    public function index(): void
    {
        $request = $this->request($_GET);
        $s = $request('s')->raw();
        $d = $request('d')->raw();
        $filter = $request('filter')->raw();
        $raw = $request('raw')->raw() !== null;
        $key = $request('key')->raw();
        $key = is_scalar($key) ? (string)$key : '';

        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex(is_string($s) ? $s : null);
        $connection = $manager->connectionForRequest(
            (string)$serverIndex,
            is_string($d) ? $d : null,
            is_string($filter) ? $filter : null
        );

        $id = $connection->id();
        $db = $connection->db();
        $charset = $connection->get('charset', false);
        $charset = is_string($charset) && $charset !== '' ? $charset : null;

        $base = [
            's' => $id,
            'd' => $db,
            'key' => $key,
        ];
        if ($filter !== null && $filter !== '') {
            $base['filter'] = (string)$filter;
        }
        if ($raw) {
            $base['raw'] = '1';
        }

        $vars = [
            'title' => 'View',
            'page_title' => ($key !== '' ? $key . ' - ' : '') . $this->app->getConfig('app.name', 'RALPH'),
            's' => $id,
            'd' => $db,
            'key' => $key,
            'key_html' => Formatter::html($key, $charset),
            'invalid_key' => $key === '',
            'exists' => false,
            'not_found' => false,
            'exception_html' => '',
            'type' => '',
            'ttl_text' => '',
            'ttl_url' => '',
            'encoding_html' => null,
            'size' => 0,
            'size_suffix' => '',
            'raw' => $raw,
            'pagination_top' => [],
            'pagination_bottom' => [],
            'string' => null,
            'rows' => [],
            'partial' => '',
            'rename_url' => '',
            'delete_key_url' => '',
            'export_url' => '',
            'edit_value_url' => '',
            'delete_value_url' => '',
            'add_value_url' => '',
        ];

        if ($key === '') {
            $this->renderPage('pages/view.tpl', $vars, ['frame'], ['frame']);
            return;
        }

        $connection->requireKeyInServerFilter($key);

        $client = $connection->client();
        $exception = '';
        $type = '';
        $exists = false;

        try {
            $type = (string)$client->type($key);
            $exists = (bool)$client->exists($key);
        } catch (ServerException $e) {
            $exception = Formatter::html($e->getMessage(), $charset);
        }

        $vars['type'] = $type;
        $vars['exception_html'] = $exception;
        $vars['exists'] = $exists;

        if (!$exists) {
            $vars['not_found'] = true;
            $this->renderPage('pages/view.tpl', $vars, ['frame'], ['frame']);
            return;
        }

        $vars['rename_url'] = Url::route('/rename', $base);
        $vars['delete_key_url'] = Url::route('/delete', $base);
        $vars['export_url'] = Url::route('/export', $base);

        $ttl = (int)$client->ttl($key);
        $vars['ttl_text'] = $ttl === -1 ? 'does not expire' : Formatter::ttl($ttl);
        $vars['ttl_url'] = Url::route('/ttl', $base + ['ttl' => $ttl]);

        try {
            $encoding = $client->object('encoding', $key);
            $vars['encoding_html'] = is_scalar($encoding) ? Formatter::html((string)$encoding, $charset) : null;
        } catch (\Throwable) {
            $vars['encoding_html'] = null;
        }

        $countPerPage = $this->app->getConfig('count_elements_page', 100);
        $countPerPage = ($countPerPage === false || $countPerPage === null) ? false : max(1, (int)$countPerPage);
        $page = (int)($request('page')->raw() ?? 1);
        if ($page < 1) {
            $page = 1;
        }

        $size = -1;
        $suffix = ' (Type Unsupported)';
        $rows = [];
        $partial = '';
        $stringData = null;

        switch ($type) {
            case 'string':
                $partial = 'partials/view_string.tpl';
                $value = (string)$client->get($key);
                $value = (string)$connection->encodeOrDecode('load', $key, $value, $raw);
                $stringData = Formatter::html($value, $charset);
                $size = strlen($value);
                $suffix = ' characters';
                $vars['edit_value_url'] = Url::route('/edit', $base + ['type' => 'string']);
                $vars['delete_value_url'] = Url::route('/delete', $base + ['type' => 'string']);
                break;

            case 'hash':
                $partial = 'partials/view_hash.tpl';
                $values = $client->hGetAll($key);
                $values = is_array($values) ? $values : [];
                foreach ($values as $k => $v) {
                    $values[$k] = (string)$connection->encodeOrDecode('load', $key, $v, $raw);
                }
                ksort($values);
                $size = count($values);
                $suffix = ' items';
                $pages = $this->paginate($values, $page, $countPerPage);
                foreach ($pages as $hkey => $value) {
                    $rows[] = [
                        'alt' => false,
                        'hkey_html' => Formatter::html((string)$hkey, $charset),
                        'value_html' => Formatter::html((string)$value, $charset),
                        'edit_url' => Url::route('/edit', $base + ['type' => 'hash', 'hkey' => (string)$hkey]),
                        'delete_url' => Url::route('/delete', $base + ['type' => 'hash', 'hkey' => (string)$hkey]),
                    ];
                }
                break;

            case 'list':
                $partial = 'partials/view_list.tpl';
                $size = (int)$client->lLen($key);
                $suffix = ' items';
                if ($countPerPage === false) {
                    $start = 0;
                    $end = $size;
                } else {
                    $start = $countPerPage * ($page - 1);
                    $end = min($start + $countPerPage, $size);
                }
                for ($i = $start; $i < $end; ++$i) {
                    $value = (string)$client->lIndex($key, $i);
                    $value = (string)$connection->encodeOrDecode('load', $key, $value, $raw);
                    $rows[] = [
                        'alt' => false,
                        'index' => $i,
                        'value_html' => Formatter::html($value, $charset),
                        'edit_url' => Url::route('/edit', $base + ['type' => 'list', 'index' => $i]),
                        'delete_url' => Url::route('/delete', $base + ['type' => 'list', 'index' => $i]),
                    ];
                }
                break;

            case 'set':
                $partial = 'partials/view_set.tpl';
                $values = $client->sMembers($key);
                $values = is_array($values) ? array_map(
                    fn($v): string => (string)$connection->encodeOrDecode('load', $key, $v, $raw),
                    $values
                ) : [];
                sort($values);
                $size = count($values);
                $suffix = ' items';
                $pages = $this->paginate($values, $page, $countPerPage);
                foreach ($pages as $value) {
                    $value = (string)$value;
                    $isKey = $connection->filteredKeyExists($value);
                    $rows[] = [
                        'alt' => false,
                        'value_html' => Formatter::html($value, $charset),
                        'link_url' => $isKey ? Url::route('/view', ['s' => $id, 'd' => $db, 'key' => $value]) : '',
                        'edit_url' => Url::route('/edit', $base + ['type' => 'set', 'value' => $value]),
                        'delete_url' => Url::route('/delete', $base + ['type' => 'set', 'value' => $value]),
                    ];
                }
                break;

            case 'zset':
                $partial = 'partials/view_zset.tpl';
                $values = $client->zRange($key, 0, -1);
                $values = is_array($values) ? array_map(
                    fn($v): string => (string)$connection->encodeOrDecode('load', $key, $v, $raw),
                    $values
                ) : [];
                $size = count($values);
                $suffix = ' items';
                $pages = $this->paginate($values, $page, $countPerPage);
                foreach ($pages as $value) {
                    $value = (string)$value;
                    $score = $client->zScore($key, $value);
                    $isKey = $connection->filteredKeyExists($value);
                    $rows[] = [
                        'alt' => false,
                        'score' => (string)$score,
                        'value_html' => Formatter::html($value, $charset),
                        'link_url' => $isKey ? Url::route('/view', ['s' => $id, 'd' => $db, 'key' => $value]) : '',
                        'edit_url' => Url::route('/edit', $base + ['type' => 'zset', 'score' => (string)$score, 'value' => $value]),
                        'delete_url' => Url::route('/delete', $base + ['type' => 'zset', 'value' => $value]),
                    ];
                }
                break;

            default:
                $partial = '';
                $size = -1;
                $suffix = ' (Type Unsupported)';
        }

        foreach ($rows as $i => &$row) {
            $row['alt'] = ($i % 2) === 1;
        }
        unset($row);

        $pagination = [];
        if ($countPerPage !== false && in_array($type, ['hash', 'list', 'set', 'zset'], true) && $size > $countPerPage) {
            $pagination = $this->buildPagination($size, $countPerPage, $page, $base);
        }

        $vars['partial'] = $partial;
        $vars['size'] = $size;
        $vars['size_suffix'] = $suffix;
        $vars['string'] = $stringData;
        $vars['rows'] = $rows;
        $vars['pagination_top'] = $pagination;
        $vars['pagination_bottom'] = $pagination;
        $vars['add_value_url'] = $partial !== 'partials/view_string.tpl'
            ? Url::route('/edit', $base + ['type' => $type])
            : '';

        $this->renderPage('pages/view.tpl', $vars, ['frame'], ['frame']);
    }

    /**
     * @param array<int|string, mixed> $values
     * @return array<int|string, mixed>
     */
    private function paginate(array $values, int $page, false|int $countPerPage): array
    {
        if ($countPerPage === false) {
            return $values;
        }

        $assoc = !array_is_list($values);
        return array_slice($values, $countPerPage * ($page - 1), $countPerPage, $assoc);
    }

    /**
     * @param array<string, mixed> $base
     * @return array<int, array{label: string, url: string, current: bool, ellipsis: bool}>
     */
    private function buildPagination(int $size, int $perPage, int $current, array $base): array
    {
        $lastPage = (int)ceil($size / $perPage);
        if ($lastPage <= 1) {
            return [];
        }

        $current = max(1, min($current, $lastPage));
        $adjacent = 3;
        $pages = [];

        if ($lastPage < 7 + ($adjacent * 2)) {
            $pages = range(1, $lastPage);
        } elseif ($current < 1 + ($adjacent * 2)) {
            $pages = array_merge(range(1, 4 + ($adjacent * 2)), ['...', $lastPage - 1, $lastPage]);
        } elseif ($lastPage - ($adjacent * 2) > $current && $current > ($adjacent * 2)) {
            $pages = array_merge(
                [1, 2, '...'],
                range($current - $adjacent, $current + $adjacent),
                ['...', $lastPage - 1, $lastPage]
            );
        } else {
            $pages = array_merge(
                [1, 2, '...'],
                range($lastPage - (2 + ($adjacent * 2)), $lastPage)
            );
        }

        $items = [];
        $items[] = [
            'label' => '←',
            'url' => $current > 1 ? Url::route('/view', $base + ['page' => $current - 1]) : '',
            'current' => false,
            'ellipsis' => false,
        ];

        foreach ($pages as $page) {
            if ($page === '...') {
                $items[] = ['label' => '...', 'url' => '', 'current' => false, 'ellipsis' => true];
                continue;
            }

            $isCurrent = (int)$page === $current;
            $items[] = [
                'label' => (string)$page,
                'url' => $isCurrent ? '' : Url::route('/view', $base + ['page' => (int)$page]),
                'current' => $isCurrent,
                'ellipsis' => false,
            ];
        }

        $items[] = [
            'label' => '→',
            'url' => $current < $lastPage ? Url::route('/view', $base + ['page' => $current + 1]) : '',
            'current' => false,
            'ellipsis' => false,
        ];

        return $items;
    }
}
