<?php
declare(strict_types=1);

namespace App\Redis;

use App\Support\Formatter;
use App\Support\Url;
use Predis\Response\ServerException;

final class KeyService
{
    public function __construct(private readonly RedisConnection $connection)
    {
    }

    public function connection(): RedisConnection
    {
        return $this->connection;
    }

    /**
     * Fetch keys using KEYS or SCAN according to the server config.
     *
     * @return array{keys: array<int, string>, reached_limit: bool}
     */
    public function fetchKeys(): array
    {
        $client = $this->connection->client();
        $filter = (string)$this->connection->get('filter', '*');
        $reachedLimit = false;

        if ((bool)$this->connection->get('keys', false)) {
            $keys = $client->keys($filter);
        } else {
            $next = 0;
            $keys = [];
            $scansize = max(1, (int)$this->connection->get('scansize', 1000));
            $scanmax = (int)$this->connection->get('scanmax', 0);

            while (true) {
                $reply = $client->scan($next, 'MATCH', $filter, 'COUNT', $scansize);
                $next = (int)$reply[0];
                $keys = array_merge($keys, $reply[1]);

                if ($next === 0) {
                    break;
                }

                if ($scanmax > 0 && count($keys) >= $scanmax) {
                    $reachedLimit = true;
                    break;
                }
            }
        }

        $keys = $this->connection->filterKeys($keys);
        sort($keys);

        return ['keys' => $keys, 'reached_limit' => $reachedLimit];
    }

    /**
     * Build a nested namespace tree with view/delete URLs for the sidebar.
     *
     * @return array{items: array<int, array<string, mixed>>, count: int, reached_limit: bool}
     */
    public function tree(int $maxKeyLen, bool $showEmptyNamespaceAsKey, ?string $currentKey = null): array
    {
        $fetched = $this->fetchKeys();
        $keys = $fetched['keys'];
        $separator = (string)$this->connection->get('separator', ':');

        $raw = [];
        foreach ($keys as $key) {
            $parts = explode($separator, $key);
            if ($showEmptyNamespaceAsKey && $parts !== [] && end($parts) === '') {
                array_pop($parts);
                if ($parts !== []) {
                    $parts[count($parts) - 1] .= ':';
                }
            }

            if ($parts === []) {
                continue;
            }

            $d = &$raw;
            for ($i = 0; $i < count($parts) - 1; ++$i) {
                if (!isset($d[$parts[$i]])) {
                    $d[$parts[$i]] = [];
                }
                $d = &$d[$parts[$i]];
            }

            $last = $parts[count($parts) - 1];
            $d[$last] = array_merge(is_array($d[$last] ?? null) ? $d[$last] : [], ['__phpredisadmin__' => true]);
            unset($d);
        }

        $items = $this->convertNodes($raw, '', $separator, $currentKey, $maxKeyLen);

        return [
            'items' => $items,
            'count' => count($keys),
            'reached_limit' => $fetched['reached_limit'],
        ];
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<int, array<string, mixed>>
     */
    private function convertNodes(
        array $raw,
        string $prefix,
        string $separator,
        ?string $currentKey,
        int $maxKeyLen
    ): array {
        $nodes = [];
        $names = array_keys($raw);
        $lastIndex = count($names) - 1;
        $faster = (bool)$this->connection->get('faster', false);
        $charset = $this->connection->get('charset', false);
        $charset = is_string($charset) && $charset !== '' ? $charset : null;

        foreach ($names as $i => $name) {
            $name = (string)$name;
            $item = is_array($raw[$name]) ? $raw[$name] : [];
            $islast = $i === $lastIndex;
            $fullkey = $prefix === '' ? $name : $prefix . $separator . $name;
            $isKey = isset($item['__phpredisadmin__']);
            $childrenRaw = $item;
            unset($childrenRaw['__phpredisadmin__']);

            if ($isKey) {
                $classes = [];
                $len = false;

                if ($currentKey !== null && $fullkey === $currentKey) {
                    $classes[] = 'current';
                }
                if ($islast) {
                    $classes[] = 'last';
                }

                if (!$faster) {
                    $type = '';
                    try {
                        $type = (string)$this->connection->client()->type($fullkey);
                    } catch (ServerException) {
                        $classes[] = 'empty';
                    }

                    $client = $this->connection->client();
                    $len = match ($type) {
                        'hash' => $client->hLen($fullkey),
                        'list' => $client->lLen($fullkey),
                        'set' => $client->sCard($fullkey),
                        'zset' => $client->zCard($fullkey),
                        default => false,
                    };
                }

                $displayName = $name;
                if ($displayName === '') {
                    $displayName = '<empty>';
                    $classes[] = 'empty';
                } elseif ($maxKeyLen > 0 && strlen($displayName) > $maxKeyLen) {
                    $displayName = substr($displayName, 0, max(8, $maxKeyLen)) . '...';
                }

                $nodes[] = [
                    'type' => 'key',
                    'name_html' => Formatter::html($displayName, $charset),
                    'title_html' => Formatter::html($displayName, $charset),
                    'fullkey_html' => Formatter::html($fullkey, $charset),
                    'classes' => implode(' ', $classes),
                    'has_len' => $len !== false,
                    'len' => $len !== false ? (int)$len : 0,
                    'view_url' => Url::route('/view', [
                        's' => $this->connection->id(),
                        'd' => $this->connection->db(),
                        'key' => $fullkey,
                    ]),
                ];
            }

            if ($childrenRaw !== []) {
                $displayFolderName = $name;
                if ($maxKeyLen > 0 && strlen($displayFolderName) > $maxKeyLen) {
                    $displayFolderName = substr($displayFolderName, 0, max(8, $maxKeyLen)) . '...';
                }

                $nodes[] = [
                    'type' => 'folder',
                    'name_html' => Formatter::html($displayFolderName, $charset),
                    'fullkey_html' => Formatter::html($fullkey, $charset),
                    'collapsed' => $fullkey !== '',
                    'is_last' => $islast,
                    'count' => count($childrenRaw),
                    'delete_url' => $fullkey !== ''
                        ? Url::route('/delete', [
                            's' => $this->connection->id(),
                            'd' => $this->connection->db(),
                            'tree' => $fullkey . $separator,
                        ])
                        : '',
                    'children' => $this->convertNodes($childrenRaw, $fullkey, $separator, $currentKey, $maxKeyLen),
                ];
            }
        }

        return $nodes;
    }
}
