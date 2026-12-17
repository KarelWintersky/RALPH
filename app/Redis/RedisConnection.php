<?php
declare(strict_types=1);

namespace App\Redis;

use App\Exceptions\ForbiddenException;
use App\Support\RedisPattern;
use Predis\Client;

final class RedisConnection
{
    /**
     * @param array<string, mixed> $server
     */
    public function __construct(
        private readonly array $server,
        private readonly Client $client
    ) {
    }

    public function client(): Client
    {
        return $this->client;
    }

    /**
     * @return array<string, mixed>
     */
    public function server(): array
    {
        return $this->server;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    public function id(): int
    {
        return (int)$this->server['id'];
    }

    public function db(): int
    {
        return (int)$this->server['db'];
    }

    public function keyMatchesFilter(string $key): bool
    {
        $filter = (string)($this->server['filter'] ?? '*');
        return $filter === '*' || RedisPattern::matches($filter, $key);
    }

    public function requireKeyInServerFilter(string $key): void
    {
        if (!$this->keyMatchesFilter($key)) {
            throw new ForbiddenException('Key is outside the configured filter for this server.');
        }
    }

    /**
     * Drop keys that only one Redis ABI would match (signed vs unsigned char).
     *
     * @param array<int, string> $keys
     * @return array<int, string>
     */
    public function filterKeys(array $keys): array
    {
        return array_values(array_filter($keys, fn(string $key): bool => $this->keyMatchesFilter($key)));
    }

    public function filteredKeyExists(string $key): bool
    {
        return $this->keyMatchesFilter($key) && (bool)$this->client->exists($key);
    }

    /**
     * Apply configured serialization (load/save) unless raw mode is requested.
     */
    public function encodeOrDecode(string $action, string $key, mixed $data, bool $raw = false): mixed
    {
        if ($raw) {
            return $data;
        }

        $serialization = $this->server['serialization'] ?? [];
        if (!is_array($serialization) || $serialization === []) {
            return $data;
        }

        foreach ($serialization as $pattern => $closures) {
            if (!is_string($pattern) || !fnmatch($pattern, $key)) {
                continue;
            }

            $callback = is_array($closures) ? ($closures[$action] ?? null) : null;
            if (is_callable($callback)) {
                return $callback($data);
            }
        }

        return $data;
    }

    public function canFlush(): bool
    {
        return !empty($this->server['flush']) && ($this->server['filter'] ?? '*') === '*';
    }
}
