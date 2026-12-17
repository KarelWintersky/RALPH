<?php
declare(strict_types=1);

namespace App\Controllers;

use App\App;
use App\Security\Csrf;
use App\Support\Formatter;
use Arris\Presenter\Template;
use Arris\Request;

abstract class BaseController
{
    protected App $app;

    public function __construct()
    {
        $this->app = App::boot();
    }

    protected function request(?array $source = null): Request
    {
        return Request::import($source ?? $_REQUEST);
    }

    /**
     * Render a page through the Arris Presenter and the shared layout.
     *
     * @param array<int, string> $css
     * @param array<int, string> $js
     */
    protected function renderPage(
        string $template,
        array $vars = [],
        array $css = [],
        array $js = [],
        int $status = 200
    ): void {
        http_response_code($status);

        $presenter = $this->app->presenter();
        $presenter->setTemplate($template);
        $presenter->setRenderType(Template::CONTENT_TYPE_HTML);
        $presenter->assign(array_merge([
            'csrf_token' => Csrf::token(),
            'csp_nonce' => $this->app->cspNonce(),
            'app_name' => (string)$this->app->getConfig('app.name', 'RALPH'),
            'page_title' => (string)$this->app->getConfig('app.name', 'RALPH'),
            'css' => array_values(array_unique(array_merge(['common'], $css))),
            'js' => array_values(array_unique(array_merge(['jquery'], $js))),
        ], $vars));

        echo $presenter->render();
    }

    protected function redirect(string $url, int $status = 302): never
    {
        header('Location: ' . $url, true, $status);
        exit;
    }

    protected function plainText(string $content, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo $content;
    }

    protected function renderTopRedirect(string $targetUrl): void
    {
        $this->renderPage('pages/top_redirect.tpl', [
            'target_url' => $targetUrl,
            'page_title' => 'Redirect',
            'title' => 'Redirect',
        ]);
    }

    protected function escape(string $value, ?string $charset = null): string
    {
        return Formatter::html($value, $charset);
    }
}
