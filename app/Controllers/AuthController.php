<?php
declare(strict_types=1);

namespace App\Controllers;

use Arris\Auth\Exception\AccountDisabledException;
use Arris\Auth\Exception\EmailNotVerifiedException;
use Arris\Auth\Exception\InvalidCredentialsException;
use Arris\Auth\Exception\InvalidEmailException;
use Arris\Auth\Exception\TooManyRequestsException;

final class AuthController extends BaseController
{
    public function showLogin(): void
    {
        if ($this->app->authService()->auth()->check()) {
            $this->redirect($this->safeReturn($_GET['return'] ?? '/'));
        }

        $return = $this->safeReturn($_GET['return'] ?? '/');

        $this->renderPage('pages/login.tpl', [
            'title' => 'Login',
            'page_title' => 'Login - ' . $this->app->getConfig('app.name', 'RALPH'),
            'error' => '',
            'email' => '',
            'remember' => false,
            'return' => $return,
        ], ['login']);
    }

    public function login(): void
    {
        $request = $this->request($_POST);

        $email = $request('email')->trim()->asString();
        $password = $request('password')->asString();
        $remember = $request('remember')->asBool();
        $postReturn = isset($_POST['return']) && is_string($_POST['return']) && $_POST['return'] !== ''
            ? $_POST['return']
            : null;
        $return = $this->safeReturn($postReturn ?? ($_GET['return'] ?? '/'));

        try {
            $this->app->authService()->auth()->login($email, $password, $remember);
            $this->redirect($return);
        } catch (InvalidCredentialsException|InvalidEmailException|AccountDisabledException|EmailNotVerifiedException) {
            $this->renderLoginError($email, $remember, $return, 'Invalid email/password');
        } catch (TooManyRequestsException) {
            $this->renderLoginError($email, $remember, $return, 'Too many login attempts. Please try again later.', 429);
        }
    }

    public function logout(): void
    {
        $this->app->authService()->auth()->logout();

        $this->redirect((bool)$this->app->getConfig('auth.required', false) ? '/login' : '/');
    }

    private function renderLoginError(string $email, bool $remember, string $return, string $message, int $status = 401): void
    {
        $this->renderPage('pages/login.tpl', [
            'title' => 'Login',
            'page_title' => 'Login - ' . $this->app->getConfig('app.name', 'RALPH'),
            'error' => $message,
            'email' => $email,
            'remember' => $remember,
            'return' => $return,
        ], ['login'], [], $status);
    }

    private function safeReturn(mixed $return): string
    {
        if (!is_string($return) || $return === '') {
            return '/';
        }

        if (!str_starts_with($return, '/') || str_starts_with($return, '//')) {
            return '/';
        }

        return $return;
    }
}
