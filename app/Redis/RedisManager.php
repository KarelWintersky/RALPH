<?php
declare(strict_types=1);

namespace App\Redis;

use App\App;
use App\Exceptions\RedisConnectionException;
use Predis\Client;
use Throwable;

final class RedisManager
{
    public function __construct(private readonly App $app)
    {
    }

    public static function parseIndex(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        return is_string($value) && ctype_digit($value) ? (int)$value : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function servers(): array
    {
        $servers = $this->app->getConfig('servers', []);
        return is_array($servers) ? array_values($servers) : [];
    }

    public function resolveServerIndex(?string $s = null): int
    {
        $servers = $this->servers();
        $requested = self::parseIndex($s);

        if ($requested !== null && isset($servers[$requested])) {
            return $requested;
        }

        if (!isset($servers[0])) {
            throw new RedisConnectionException('Unknown server.');
        }

        return 0;
    }

    /**
     * Build the effective server configuration with global defaults applied.
     *
     * @return array<string, mixed>
     */
    public function serverConfig(int $index, ?string $d = null, ?string $filter = null): array
    {
        $servers = $this->servers();
        if (!isset($servers[$index])) {
            throw new RedisConnectionException('Unknown server.');
        }

        $server = $servers[$index];

        $server['id'] = $index;
        $server['host'] = (string)($server['host'] ?? '127.0.0.1');
        $server['name'] = $server['name'] ?? $server['host'];
        $server['port'] = $server['port'] ?? (str_contains($server['host'], ':') ? 0 : 6379);
        $server['scheme'] = !empty($server['scheme']) ? (string)$server['scheme'] : 'tcp';
        $server['path'] = (string)($server['path'] ?? '');
        $server['charset'] = !empty($server['charset']) ? (string)$server['charset'] : false;

        if (!isset($server['db'])) {
            $requestedDb = self::parseIndex($d);
            $server['db'] = $requestedDb ?? 0;
        } else {
            $server['db'] = (int)$server['db'];
        }

        if (!isset($server['filter'])) {
            $server['filter'] = '*';
        }

        // Filter from GET param applies only when no server restriction is configured.
        if ($filter !== null && $filter !== '' && $server['filter'] === '*') {
            $server['filter'] = $filter;
            if (!str_contains($server['filter'], '*')) {
                $server['filter'] .= '*';
            }
        }

        $server['seperator'] = (string)($server['seperator'] ?? $this->app->getConfig('seperator', ':'));
        $server['keys'] = (bool)($server['keys'] ?? $this->app->getConfig('keys', false));
        $server['scansize'] = (int)($server['scansize'] ?? $this->app->getConfig('scansize', 1000));
        $server['scanmax'] = (int)($server['scanmax'] ?? $this->app->getConfig('scanmax', 0));

        if (!isset($server['serialization'])) {
            $server['serialization'] = $this->app->getConfig('serialization', []);
        }
        if (!is_array($server['serialization'])) {
            $server['serialization'] = [];
        }

        $server['hide'] = (bool)($server['hide'] ?? $this->app->getConfig('hideEmptyDBs', false));
        $server['flush'] = (bool)($server['flush'] ?? false);
        $server['faster'] = (bool)($server['faster'] ?? $this->app->getConfig('faster', false));

        return $server;
    }

    /**
     * @param array<string, mixed> $server
     */
    public function connect(array $server): RedisConnection
    {
        try {
            if ($server['scheme'] === 'unix' && $server['path'] !== '') {
                $client = new Client(['scheme' => 'unix', 'path' => $server['path']]);
            } elseif (!$server['port']) {
                $client = new Client($server['host']);
            } else {
                $client = new Client($server['scheme'] . '://' . $server['host'] . ':' . $server['port']);
            }

            $client->connect();

            if (isset($server['auth']) && $server['auth'] !== '') {
                $client->auth($server['auth']);
            }

            if ((int)$server['db'] !== 0) {
                $client->select((int)$server['db']);
            }
        } catch (Throwable $e) {
            throw new RedisConnectionException($e->getMessage(), $e);
        }

        return new RedisConnection($server, $client);
    }

    public function connection(array $server): RedisConnection
    {
        return $this->connect($server);
    }

    public function connectionForRequest(?string $s = null, ?string $d = null, ?string $filter = null): RedisConnection
    {
        $index = $this->resolveServerIndex($s);
        $server = $this->serverConfig($index, $d, $filter);

        return $this->connect($server);
    }
}
