<?php
declare(strict_types=1);

namespace App\Auth;

use App\App;
use Arris\Auth\Auth;
use Arris\Auth\AuthConfig;
use Arris\Auth\Session;
use Arris\Auth\Session\PDOSessionHandler;
use PDO;
use RuntimeException;

final class AuthService
{
    private ?PDO $pdo = null;
    private bool $schemaEnsured = false;
    private ?AuthConfig $config = null;

    public function __construct(private readonly App $app)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $path = (string)$this->app->getConfig('auth.sqlite_path', 'ralph.sqlite');
        if ($path === '') {
            throw new RuntimeException('auth.sqlite_path is not configured');
        }

        $dir = dirname($path);
        if ($dir !== '' && !is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $this->pdo = $pdo;
    }

    /**
     * Apply the Arris.Auth SQLite schema idempotently.
     */
    public function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }

        $schemaFile = dirname(__DIR__, 2)
            . '/vendor/karelwintersky/arris.auth/_database/schema_sqlite.sql';

        if (!is_file($schemaFile)) {
            throw new RuntimeException('Arris.Auth SQLite schema not found: ' . $schemaFile);
        }

        $sql = file_get_contents($schemaFile);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('Unable to read Arris.Auth SQLite schema');
        }

        $this->pdo()->exec($sql);
        $this->schemaEnsured = true;
    }

    public function config(bool $autoInitialize = true): AuthConfig
    {
        if ($this->config instanceof AuthConfig) {
            if ($this->config->getAutoInitialize() !== $autoInitialize) {
                $this->config->setAutoInitialize($autoInitialize);
            }
            return $this->config;
        }

        $sessionName = (string)$this->app->getConfig('auth.session_name', 'ralph');
        $rememberName = (string)$this->app->getConfig('auth.remember_cookie_name', $sessionName . '_remember');

        $config = (new AuthConfig())
            ->setSessionName($sessionName)
            ->setSessionCookie($this->cookieOptions())
            ->setRememberCookieName($rememberName)
            ->setRememberTtl(max(0, (int)$this->app->getConfig('auth.remember_ttl', 2592000)))
            ->setAllowInsecureHttp(!$this->isHttps() || (bool)$this->app->getConfig('auth.allow_insecure_http', false))
            ->setAutoInitialize($autoInitialize)
            ->setLogger($this->app->logger());

        return $this->config = $config;
    }

    /**
     * @return array{path: string, domain: string, secure: bool, httponly: bool, samesite: string}
     */
    public function cookieOptions(): array
    {
        $cookie = $this->app->getConfig('auth.cookie', []);
        if (!is_array($cookie)) {
            $cookie = [];
        }

        $secure = $cookie['secure'] ?? 'auto';
        if ($secure === 'auto') {
            $secure = $this->isHttps();
        } else {
            $secure = (bool)$secure;
        }

        return [
            'path' => (string)($cookie['path'] ?? '/'),
            'domain' => (string)($cookie['domain'] ?? ''),
            'secure' => $secure,
            'httponly' => (bool)($cookie['httponly'] ?? true),
            'samesite' => (string)($cookie['samesite'] ?? 'Lax'),
        ];
    }

    /**
     * Start the PHP session for an HTTP request.
     */
    public function startSession(): void
    {
        $config = $this->config(true);
        $options = $this->cookieOptions();
        $handler = null;

        if ((bool)$this->app->getConfig('auth.required', false)) {
            $this->ensureSchema();
            $handler = new PDOSessionHandler($this->pdo(), 'sessions');
            $config->setSessionHandler($handler);
        }

        $options['lifetime'] = 0;
        Session::start($config->getSessionName(), $options, $handler);
    }

    /**
     * Build the Auth instance for the current request (or CLI).
     */
    public function auth(bool $autoInitialize = true): Auth
    {
        $this->ensureSchema();

        return new Auth($this->pdo(), $this->config($autoInitialize));
    }

    public function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }

        if (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
            && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }

        return (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }
}
