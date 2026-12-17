#!/usr/bin/env php
<?php
declare(strict_types=1);

use App\App;
use Arris\Auth\Exception\AuthException;
use Arris\Auth\Exception\InvalidEmailException;
use Arris\Auth\Exception\InvalidPasswordException;
use Arris\Auth\Exception\TooManyRequestsException;
use Arris\Auth\Exception\UserAlreadyExistsException;
use Arris\Auth\Role;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\table;
use function Laravel\Prompts\text;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$ralphPhar = __DIR__ . '/ralph.phar';
if (is_file($ralphPhar)) {
    require $ralphPhar;
} else {
    require __DIR__ . '/vendor/autoload.php';
}

function ralph_usage(): void
{
    echo "Usage: php admin_register.php [--create] [--delete[=EMAIL]] [--set-password[=EMAIL]]\n\n";
    echo "  (no arguments)             list users\n";
    echo "  --create                   create an ADMIN user interactively\n";
    echo "  --delete[=EMAIL]           delete a user (interactive selection if EMAIL omitted)\n";
    echo "  --set-password[=EMAIL]     set a new password (interactive selection if EMAIL omitted)\n";
}

$args = array_slice($argv, 1);
$command = 'list';
$target = null;

foreach ($args as $arg) {
    if ($arg === '--create') {
        $command = 'create';
    } elseif ($arg === '--delete') {
        $command = 'delete';
    } elseif (str_starts_with($arg, '--delete=')) {
        $command = 'delete';
        $target = substr($arg, strlen('--delete='));
    } elseif ($arg === '--set-password') {
        $command = 'set-password';
    } elseif (str_starts_with($arg, '--set-password=')) {
        $command = 'set-password';
        $target = substr($arg, strlen('--set-password='));
    } elseif ($arg === '--help' || $arg === '-h') {
        ralph_usage();
        exit(0);
    } elseif (in_array($command, ['delete', 'set-password'], true) && $target === null) {
        $target = $arg;
    } else {
        fwrite(STDERR, "Unknown argument: {$arg}\n");
        ralph_usage();
        exit(1);
    }
}

try {
    $app = App::boot();
    $service = $app->authService();
    $service->ensureSchema();
    $pdo = $service->pdo();
    $auth = $service->auth(false);
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

/**
 * @return array<int, string>
 */
function ralph_user_emails(PDO $pdo): array
{
    return $pdo->query('SELECT email FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

function ralph_find_user_id(PDO $pdo, string $email): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([trim($email)]);
    $id = $stmt->fetchColumn();

    return $id === false ? null : (int)$id;
}

function ralph_pick_user(PDO $pdo, ?string $target): ?string
{
    if ($target !== null && trim($target) !== '') {
        return trim($target);
    }

    $emails = ralph_user_emails($pdo);
    if ($emails === []) {
        info('No users found.');
        return null;
    }

    return select('Select user', $emails);
}

if ($command === 'list') {
    $rows = $pdo->query('SELECT id, email, username, verified, roles_mask, last_login, registered FROM users ORDER BY id')->fetchAll();
    if ($rows === []) {
        info('No users found.');
        exit(0);
    }

    $roles = Role::map();
    $tableRows = [];
    foreach ($rows as $row) {
        $mask = (int)$row['roles_mask'];
        $names = [];
        foreach ($roles as $name => $bit) {
            if (($mask & $bit) === $bit) {
                $names[] = $name;
            }
        }

        $tableRows[] = [
            (string)$row['id'],
            (string)$row['email'],
            (string)($row['username'] ?? ''),
            $row['verified'] ? 'yes' : 'no',
            implode(',', $names),
            $row['last_login'] ? date('Y-m-d H:i:s', (int)$row['last_login']) : 'never',
        ];
    }

    table(['ID', 'Email', 'Username', 'Verified', 'Roles', 'Last login'], $tableRows);
    exit(0);
}

if ($command === 'create') {
    $email = text(
        label: 'Email',
        required: true,
        validate: static fn(string $value): ?string => filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false
            ? null
            : 'Invalid email address'
    );

    $newPassword = password(
        label: 'Password',
        required: true,
        validate: static fn(string $value): ?string => strlen($value) >= 8
            ? null
            : 'Password must be at least 8 characters'
    );

    password(
        label: 'Confirm password',
        required: true,
        validate: static fn(string $value): ?string => hash_equals($newPassword, $value)
            ? null
            : 'Passwords do not match'
    );

    try {
        $user = $auth->register(
            email: trim($email),
            password: $newPassword,
            username: null,
            verified: true,
            rolesMask: Role::ADMIN
        );
        info("User created: #{$user->id} {$user->email} (ADMIN)");
        exit(0);
    } catch (InvalidEmailException) {
        error('Invalid email address.');
    } catch (InvalidPasswordException) {
        error('Invalid password.');
    } catch (UserAlreadyExistsException) {
        error('A user with this email address already exists.');
    } catch (TooManyRequestsException) {
        error('Too many requests. Try again later.');
    } catch (AuthException $e) {
        error($e->getMessage());
    }

    exit(1);
}

if ($command === 'delete') {
    $email = ralph_pick_user($pdo, $target);
    if ($email === null) {
        exit(0);
    }

    $userId = ralph_find_user_id($pdo, $email);
    if ($userId === null) {
        error("Unknown user: {$email}");
        exit(1);
    }

    if (!confirm("Delete user {$email}?", default: false)) {
        info('Cancelled.');
        exit(0);
    }

    try {
        $auth->deleteUser($userId);
        info("User deleted: {$email}");
        exit(0);
    } catch (Throwable $e) {
        error($e->getMessage());
        exit(1);
    }
}

if ($command === 'set-password') {
    $email = ralph_pick_user($pdo, $target);
    if ($email === null) {
        exit(0);
    }

    $userId = ralph_find_user_id($pdo, $email);
    if ($userId === null) {
        error("Unknown user: {$email}");
        exit(1);
    }

    $newPassword = password(
        label: 'New password',
        required: true,
        validate: static fn(string $value): ?string => strlen($value) >= 8
            ? null
            : 'Password must be at least 8 characters'
    );

    password(
        label: 'Confirm new password',
        required: true,
        validate: static fn(string $value): ?string => hash_equals($newPassword, $value)
            ? null
            : 'Passwords do not match'
    );

    try {
        $auth->changePassword($userId, $newPassword);
        info("Password updated for {$email}");
        exit(0);
    } catch (Throwable $e) {
        error($e->getMessage());
        exit(1);
    }
}

ralph_usage();
