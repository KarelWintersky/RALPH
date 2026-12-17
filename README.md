# RALPH

Веб-интерфейс для управления базами Redis, переписанный на
[Arris µFramework](https://github.com/KarelWintersky) (Arris, Arris.Config,
Arris.Router, Arris.Request, Arris.Presenter/Smarty, Arris.Auth, Arris.AppLogger).

Поведение и формат query-параметров (`s`, `d`, `key`, `type`, `filter`, `page`,
`raw` и т.д.) соответствуют `phpRedisAdmin`, но приложение целиком новое:
единая точка входа, контроллеры, сервисы и Smarty-шаблоны.

## Требования

- PHP 8.2+ с расширениями: `json`, `mbstring`, `pdo_sqlite`, `sqlite3`, `curl`,
  `intl`, `readline`, `simplexml`
- Composer 2
- веб-сервер с FastCGI (nginx + php-fpm) или встроенный сервер PHP
- Redis

## Структура

```
app/                    PHP-код (PSR-4 App\)
  App.php               загрузчик конфига, бутстрап, сервисы
  Auth/                 Arris.Auth (SQLite, сессии, remember-me)
  Controllers/          контроллеры маршрутов
  Exceptions/           HTTP-исключения
  Http/                 Routes.php и middleware (CSRF, Auth)
  Redis/                RedisManager, RedisConnection, KeyService
  Security/             CSRF-токен
  Support/              Formatter, RedisPattern, Url, compat-шим логгера
public/
  index.php             единственная точка входа (web-root)
  assets/               css/, js/, images/ — статика отдаётся веб-сервером
templates/              Smarty-шаблоны (layout, pages, partials)
cache/                  Smarty compile cache (должен быть writable)
logs/                   логи приложения (должен быть writable)
debian/                 упаковка пакета `ralph`
admin_register.php      CLI-управление пользователями Arris.Auth
ralph.yaml              локальный конфиг (не коммитится)
ralph.yaml.dist         пример конфига
ralph.sqlite            SQLite-БД Arris.Auth (путь задаётся в конфиге)
composer.json
```

## Установка для разработки

```bash
composer install
cp ralph.yaml.dist ralph.yaml
php -S 127.0.0.1:8080 -t public
```

Открыть `http://127.0.0.1:8080/`.

## Конфигурация

Путь к конфигу определяется так: аргумент/`RALPH_CONFIG` → иначе
`ralph.yaml` в корне проекта (на каталог выше `public/`). В nginx:

```nginx
fastcgi_param RALPH_CONFIG /var/www/ralph/ralph.yaml;
```

Все относительные пути (`paths.*`, `auth.sqlite_path`) разрешаются относительно
каталога, в котором лежит `ralph.yaml`. Дефолты заданы в
`App\App::getDefaultConfig()` и перекрываются значениями YAML (`null` удаляет
ключ).

Основные ключи `ralph.yaml`:

| Ключ | Назначение | По умолчанию |
|---|---|---|
| `app.name` | Имя приложения | `RALPH` |
| `app.debug` | Отладка (подробности на странице ошибки, force compile Smarty) | `false` |
| `paths.templates` | Каталог шаблонов | `templates` |
| `paths.cache` | Каталог кеша Smarty | `cache` |
| `paths.logs` | Каталог логов | `logs` |
| `auth.required` | Требовать вход для всех маршрутов, кроме `/login` | `false` |
| `auth.sqlite_path` | Путь к SQLite Arris.Auth | `ralph.sqlite` |
| `auth.session_name` | Имя cookie сессии | `ralph` |
| `auth.remember_cookie_name` | Имя cookie remember-me | `ralph_remember` |
| `auth.remember_ttl` | Время жизни remember-me, сек | `2592000` |
| `auth.cookie.*` | `path`, `domain`, `secure` (`auto`/bool), `httponly`, `samesite` | `path=/`, `secure=auto`, `httponly=true`, `samesite=Lax` |
| `servers[]` | Список серверов Redis (`name`, `host`, `port`, `auth`, `scheme`, `path`, `db`, `databases`, `filter`, `hide`, `flush`, `charset`, `keys`, `seperator`, `scansize`, `scanmax`, `serialization`) | — |
| `seperator` | Разделитель namespace по умолчанию | `:` |
| `showEmptyNamespaceAsKey` | Показывать пустой namespace как ключ | `false` |
| `hideEmptyDBs` | Скрывать пустые БД | `false` |
| `faster` | Не запрашивать типы/длины ключей в дереве | `false` |
| `maxkeylen` | Максимальная длина ключа в UI | `100` |
| `count_elements_page` | Элементов на странице (ложь/`null` — без пагинации) | `100` |
| `keys` | Использовать `KEYS` вместо `SCAN` | `false` |
| `scansize` | `COUNT` для `SCAN` | `1000` |
| `scanmax` | Максимум ключей при `SCAN` (`0` — без лимита) | `0` |
| `serialization` | Матчинг по маске → callable `load`/`save` (только из PHP-конфига) | `{}` |

`flush` в описании сервера разрешает очистку БД (`POST /flush`) только при
`filter: '*'`.

## Аутентификация

Используется `karelwintersky/arris.auth` (namespace `Arris\Auth\`) с SQLite-БД.
Схема `_database/schema_sqlite.sql` применяется идемпотентно автоматически при
первом обращении к БД (при `auth.required: true` или в CLI).

- Вход — по **email и паролю** (`/login`).
- `auth.required: true` — все маршруты кроме `/login` требуют сессию;
  неавторизованный редиректится на `/login?return=...`.
- `auth.required: false` — проект открыт, проверка доступа не выполняется.
- Remember-me включён через cookie + `users_tokens` (`login(..., remember: true)`).
- Роль пользователей — `ADMIN`; саморегистрации, подтверждения email, сброса
  пароля и почты нет.

### CLI: `admin_register.php`

```bash
php admin_register.php                                  # список пользователей
php admin_register.php --create                         # создать ADMIN (интерактивно)
php admin_register.php --delete=user@example.com        # удалить (без email — выбор из списка)
php admin_register.php --set-password=user@example.com  # задать новый пароль
```

Пароль вводится скрыто (Laravel Prompts), минимум 8 символов. Скрипт использует
тот же `ralph.yaml`, что и приложение (`RALPH_CONFIG` или файл в корне).

## Маршруты

| Метод | Маршрут | Назначение |
|---|---|---|
| GET | `/` | дерево ключей (sidebar) + iframe |
| GET | `/view` | просмотр ключа |
| GET/POST | `/edit` | создание/редактирование ключа и значений |
| POST | `/delete` | удаление ключа/значения/дерева/batch (AJAX) |
| GET/POST | `/rename` | переименование ключа |
| GET/POST | `/ttl` | изменение TTL |
| POST | `/save` | `SAVE` Redis |
| GET/POST | `/import` | импорт команд Redis |
| GET/POST | `/export` | экспорт (Redis commands / JSON) |
| POST | `/flush` | `FLUSHDB` (если разрешено конфигом) |
| GET | `/info` | `INFO` Redis |
| POST | `/info` | сброс статистики (`CONFIG RESETSTAT`) |
| GET | `/overview` | обзор серверов |
| GET/POST | `/login` | вход по email/паролю |
| POST | `/logout` | выход |

Старые URL вида `/view.php?...` не поддерживаются.

## Безопасность

- CSRF-токен сессии: проверяется на всех POST (поле `csrf` или заголовок
  `X-CSRF-Token`), сравнение через `hash_equals`.
- Заголовки `X-Content-Type-Options`, `X-Frame-Options`, CSP с nonce для
  inline-скриптов.
- Ключи проверяются на соответствие `filter` сервера (как в апстриме).
- Ошибки подключения к Redis и HTTP-ошибки выводятся страницей ошибки через
  Arris Presenter (без `die()`).
- Публичный web-root — только `public/`; конфиг, SQLite, шаблоны, код, `vendor`
  и `original/` наружу не отдаются.

## Права доступа

Веб-серверу (например, `www-data`) должны быть доступны на запись:

- `cache/` (Smarty compile cache)
- `logs/`
- `ralph.sqlite` (файл и каталог для его создания)

## Сборка пакета Debian

```bash
make build   # composer install --no-dev + dpkg-buildpackage
```

Пакет называется `ralph`, устанавливается в `/var/www/ralph`. `debian/postinst`:

- создаёт `ralph.yaml` из `ralph.yaml.dist`, если его ещё нет;
- создаёт `ralph.sqlite` и выставляет права на `cache/`, `logs/`, `ralph.sqlite`
  для пользователя nginx (или `www-data`).

Пример nginx-vhost:

```nginx
server {
    listen 80;
    server_name ralph.local;

    root /var/www/ralph/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param RALPH_CONFIG /var/www/ralph/ralph.yaml;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
}
```

## Примечание по зависимостям

В `composer.json` Arris-пакеты подключены через локальные path-репозитории
`/var/www.arris/*` (они не опубликованы на Packagist). В `composer.json` также
отключена блокировка «небезопасных» версий (`config.audit.block-insecure`),
поскольку версии `predis/predis` и `smarty/smarty` закреплены Arris-пакетами.
