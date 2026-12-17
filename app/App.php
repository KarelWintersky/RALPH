<?php
declare(strict_types=1);

namespace App;

use App\Auth\AuthService;
use Arris\App as BaseApp;
use Arris\AppLogger;
use Arris\AppLogger\Monolog\Handler\StreamHandler;
use Arris\AppLogger\Monolog\Logger as MonologLogger;
use Arris\Presenter\Template;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Application bootstrap, config loader and service registry.
 */
final class App extends BaseApp
{
    private static ?self $booted = null;

    private string $configFile = '';
    private string $baseDir = '';
    private ?AuthService $authService = null;
    private string $cspNonce = '';

    /**
     * Defaults for ralph.yaml. Values from the YAML file override these;
     * an explicit `null` in YAML removes a key.
     */
    protected function getDefaultConfig(): array
    {
        return [
            'app' => [
                'name' => 'RALPH',
                'debug' => false,
            ],
            'paths' => [
                'templates' => 'templates',
                'cache' => 'cache',
                'logs' => 'logs',
            ],
            'auth' => [
                'required' => false,
                'sqlite_path' => 'ralph.sqlite',
                'session_name' => 'ralph',
                'remember_cookie_name' => 'ralph_remember',
                'remember_ttl' => 2592000,
                'allow_insecure_http' => false,
                'cookie' => [
                    'path' => '/',
                    'domain' => '',
                    'secure' => 'auto',
                    'httponly' => true,
                    'samesite' => 'Lax',
                ],
            ],
            'servers' => [],
            'separator' => ':',
            'showEmptyNamespaceAsKey' => false,
            'hideEmptyDBs' => false,
            'faster' => false,
            'maxkeylen' => 100,
            'count_elements_page' => 100,
            'keys' => false,
            'scansize' => 1000,
            'scanmax' => 0,
            'serialization' => [],
        ];
    }

    /**
     * Boot the application: resolve and load the config, normalize paths,
     * initialize logging and register core services.
     */
    public static function boot(?string $configFile = null): static
    {
        if (App::$booted instanceof self) {
            return App::$booted;
        }

        App::setApplicationClass(App::class);

        $resolved = App::resolveConfigFile($configFile);
        $app = App::getInstance([$resolved]);

        $app->configFile = $resolved;
        $app->baseDir = dirname($resolved);
        App::$booted = $app;

        $app->normalizePaths();
        $app->bootLogger();
        $app->registerServices();

        return $app;
    }

    /**
     * Whether the application code is executing from inside a PHAR.
     */
    private static function isRunningFromPhar(): bool
    {
        return str_starts_with(__DIR__, 'phar://');
    }

    /**
     * Filesystem root of the project (directory containing ralph.yaml / ralph.phar).
     */
    private static function appRoot(): string
    {
        if (self::isRunningFromPhar()) {
            $phar = \Phar::running(false);
            if ($phar !== '') {
                return dirname($phar);
            }
        }

        return dirname(__DIR__);
    }

    /**
     * Config path resolution: explicit argument -> RALPH_CONFIG env -> ./ralph.yaml.
     */
    private static function resolveConfigFile(?string $configFile): string
    {
        $envPath = getenv('RALPH_CONFIG');
        if ($configFile === null || $configFile === '') {
            $configFile = ($envPath !== false && $envPath !== '')
                ? $envPath
                : self::appRoot() . '/ralph.yaml';
        }

        $resolved = realpath($configFile);
        if ($resolved === false || !is_file($resolved)) {
            throw new RuntimeException(sprintf('Configuration file not found: %s', $configFile));
        }

        return $resolved;
    }

    /**
     * Resolve relative paths from the config against the directory containing ralph.yaml.
     * Templates bundled into the PHAR stay inside the PHAR; writable paths
     * (cache, logs, sqlite) always resolve on the real filesystem.
     */
    private function normalizePaths(): void
    {
        $pharRoot = self::isRunningFromPhar() ? dirname(__DIR__) : '';

        foreach (['paths.templates', 'paths.cache', 'paths.logs', 'auth.sqlite_path'] as $key) {
            $value = $this->getConfig($key);
            if (!is_string($value) || $value === '') {
                continue;
            }

            if (str_starts_with($value, '/') || str_starts_with($value, 'phar://')) {
                continue;
            }

            if ($key === 'paths.templates' && $pharRoot !== '') {
                $this->setConfig($key, $pharRoot . '/' . ltrim($value, '/'));
            } else {
                $this->setConfig($key, $this->baseDir . '/' . ltrim($value, '/'));
            }
        }
    }

    private function bootLogger(): void
    {
        $logsDir = (string)$this->getConfig('paths.logs');
        if ($logsDir !== '' && !is_dir($logsDir)) {
            @mkdir($logsDir, 0775, true);
        }

        $level = $this->getConfig('app.debug', false)
            ? MonologLogger::DEBUG
            : MonologLogger::INFO;

        AppLogger::init((string)$this->getConfig('app.name', 'RALPH'), '', [
            'default_logfile_path' => rtrim($logsDir, '/') . '/',
            'default_log_level' => $level,
            'default_log_file' => 'ralph.log',
            'deferred_scope_creation' => true,
            'deferred_scope_separate_files' => false,
        ]);

        AppLogger::addScope('app', [
            ['ralph.log', $level, ['handler' => StreamHandler::class]],
        ]);
    }

    private function registerServices(): void
    {
        $this->addService('logger', $this->logger());
        $this->addService('presenter', $this->presenter());
    }

    public function logger(string $scope = 'app'): LoggerInterface
    {
        return AppLogger::scope($scope);
    }

    /**
     * HTTP-specific bootstrap: start the session (and auth storage when required).
     */
    public function startHttp(): void
    {
        $this->cspNonce = bin2hex(random_bytes(16));
        $this->sendSecurityHeaders();

        $this->authService()->startSession();
    }

    public function cspNonce(): string
    {
        return $this->cspNonce;
    }

    private function sendSecurityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: sameorigin');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "script-src 'self' 'nonce-{$this->cspNonce}'; "
            . "style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data:; "
            . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'"
        );
    }

    public function authService(): AuthService
    {
        return $this->authService ??= new AuthService($this);
    }

    public function presenter(array $options = []): Template
    {
        return Template::make(array_merge([
            'setTemplateDir' => (string)$this->getConfig('paths.templates'),
            'setCompileDir' => (string)$this->getConfig('paths.cache') . '/smarty',
            'setConfigDir' => (string)$this->getConfig('paths.templates'),
            'setForceCompile' => (bool)$this->getConfig('app.debug', false),
        ], $options), $this->logger());
    }

    public function baseDir(?string $append = null): string
    {
        return $append === null ? $this->baseDir : $this->baseDir . '/' . ltrim($append, '/');
    }

    public function configFile(): string
    {
        return $this->configFile;
    }

    /**
     * Render an error page through the presenter.
     */
    public function renderError(Throwable $e, int $status = 500): void
    {
        $this->logger()->error($e->getMessage(), ['exception' => $e]);

        http_response_code($status);

        $debug = (bool)$this->getConfig('app.debug', false);

        $template = $this->presenter();
        $template->setTemplate('pages/error.tpl');
        $template->setRenderType(Template::CONTENT_TYPE_HTML);

        $message = match (true) {
            $status === 404 => 'The requested page was not found.',
            $e instanceof \App\Exceptions\HttpException && $e->statusCode() < 500 => $e->getMessage(),
            $e instanceof \App\Exceptions\RedisConnectionException => 'Cannot connect to Redis: ' . $e->getMessage(),
            default => 'An error occurred.',
        };

        $template->assign([
            'app_name' => (string)$this->getConfig('app.name', 'RALPH'),
            'page_title' => ($status === 404 ? 'Not Found' : 'Error') . ' - ' . $this->getConfig('app.name', 'RALPH'),
            'css' => ['common'],
            'js' => ['jquery'],
            'csp_nonce' => $this->cspNonce,
            'csrf_token' => session_status() === PHP_SESSION_ACTIVE ? ($_SESSION['_csrf_token'] ?? '') : '',
            'title' => $status === 404 ? 'Not Found' : ($status === 403 ? 'Forbidden' : ($status === 405 ? 'Method Not Allowed' : 'Error')),
            'status' => $status,
            'message' => $message,
            'details' => $debug ? $e->getMessage() : '',
        ]);

        echo $template->render();
    }
}
