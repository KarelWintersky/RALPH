# TODO — RALPH: рерайт phpRedisAdmin на Arris + Smarty

Рерайт `phpRedisAdmin` (апстрим `erik-dubbelboer/php-redis-admin` v1.29.0 лежит
в `original/` как референс поведения и **не коммитится**) на экосистему Arris:
единая точка входа `public/index.php`, Smarty-шаблоны через
`karelwintersky/arris.presenter`, аутентификация на `karelwintersky/arris.auth`,
конфиг `ralph.yaml`.

## Зафиксированные решения

- **Docker не используется**, PHAR не делаем — обычный деплой дерева проекта
  (плюс deb-пакет `ralph`).
- **Рерайт, не перенос кода:** `original/` — источник поведения (маршруты,
  параметры, формат AJAX-ответов, CSS/JS/картинки). PHP, контроллеры, сервисы
  и шаблоны написаны заново на API Arris.
- **Единая точка входа:** `public/index.php`, web-root — `public/`
  (`index.php` + `assets/css|js|images`); остальное — вне web-рута.
- **Каталоги:** `app/` (PSR-4 `App\`), `public/`, `templates/`, `cache/`,
  `logs/`, `debian/`, `vendor/` (gitignored).
- **Конфиг:** `ralph.yaml` в корне проекта, пример — `ralph.yaml.dist`;
  путь передаётся из nginx через `RALPH_CONFIG`, по умолчанию `index.php` читает
  `ralph.yaml` из корня (на каталог выше `public/`). Все относительные пути
  разрешаются от каталога, где лежит `ralph.yaml`.
- **Дефолты и загрузчик:** `App\App extends \Arris\App` — `getDefaultConfig()`
  (дефолты YAML), `boot()` (загрузка конфига, нормализация путей, логгер,
  Presenter, `startHttp()` с сессией и security-заголовками).
- **БД для auth:** SQLite, путь — `auth.sqlite_path` в `ralph.yaml`
  (по умолчанию `ralph.sqlite` в корне).
- **Аутентификация:** `karelwintersky/arris.auth` (`Arris\Auth\Auth`), вход
  только по email и паролю; роль `ADMIN`; саморегистрации/подтверждения
  email/сброса пароля/почты нет; пользователи — через `admin_register.php`.
  - `auth.required: false` по умолчанию в `ralph.yaml.dist` (открытый режим).
  - `auth.required: true` → все маршруты кроме `/login` требуют сессию,
    неавторизованный редиректится на `/login?return=...`.
  - Remember-me: cookie + сессия (`login(..., remember: true)`).
- **CSRF:** единый токен сессии, проверка всех POST (поле `csrf` или заголовок
  `X-CSRF-Token`), `hash_equals`.
- **Статика** отдаётся веб-сервером напрямую из `public/assets`.
- **Старые URL** (`/view.php?...`) не поддерживаются.
- **Ошибки** подключения к Redis и HTTP-ошибки — страница ошибки через Presenter.
- **Тесты:** PHPUnit отложены (отдельным решением); проверка — ручная.
- **Коммиты:** патч-версии, формат `X.Y.Z` + пустая строка + список `- ...`,
  без push.

## Структура

```
RALPH/
  original/               # апстрим v1.29.0, НЕ коммитится (gitignored)
  app/
    App.php               # bootstrap, config loader, defaults, сервисы
    Auth/AuthService.php  # PDO SQLite, schema, AuthConfig, сессия
    Controllers/          # BaseController + контроллеры маршрутов
    Exceptions/           # HttpException, Forbidden, BadRequest, RedisConnection
    Http/Routes.php       # маршруты Arris\AppRouter + middleware
    Http/Middleware/      # CsrfMiddleware, AuthMiddleware
    Redis/                # RedisManager, RedisConnection, KeyService
    Security/Csrf.php     # CSRF-токен сессии
    Support/              # Formatter, RedisPattern, Url, compat.php
  public/
    index.php             # единственная точка входа
    assets/               # css/ js/ images/
  templates/
    layout.tpl
    pages/                # index, view, edit, rename, ttl, import, export, info, overview, login, save, error, top_redirect
    partials/             # tree, pagination, view_string|hash|list|set|zset
  cache/                  # Smarty compile cache, writable (gitignored)
  logs/                   # логи Arris.AppLogger, writable (gitignored)
  debian/                 # пакет ralph
  admin_register.php      # CLI: список/создание/удаление/смена пароля
  composer.json / lock
  ralph.yaml.dist
  ralph.yaml              # gitignored
  ralph.sqlite            # gitignored
  Makefile                # install / build / serve
  README.md
  TODO.md
```

## Маршруты

| Маршрут | Метод | Назначение |
|---|---|---|
| `/` | GET | дерево ключей (sidebar) + iframe |
| `/view` | GET | просмотр ключа |
| `/edit` | GET/POST | редактирование/создание |
| `/delete` | POST | удаление ключа/поля/элемента/дерева/batch (AJAX) |
| `/rename` | GET/POST | переименование |
| `/ttl` | GET/POST | смена TTL |
| `/save` | POST | `SAVE` Redis |
| `/import` | GET/POST | импорт команд |
| `/export` | GET/POST | экспорт (Redis/JSON) |
| `/flush` | POST | `FLUSHDB` (если `flush: true` и `filter: '*'`) |
| `/info` | GET/POST | `INFO` Redis / `CONFIG RESETSTAT` |
| `/overview` | GET | обзор серверов |
| `/login` | GET/POST | вход (Arris.Auth) |
| `/logout` | POST | выход |

AJAX-эндпоинты `/delete`, `/flush` возвращают plain-text (как раньше) — URL
для редиректа верхнего окна `/` с `frame=...` или пустую строку.

## Этапы

### Этап 0. База и репозиторий — ВЫПОЛНЕНО
- [x] Апстрим v1.29.0 в `original/` (не коммитится, `.gitignore`).
- [x] Локальные отличия учтены (CSRF, security headers, CSP nonce, фильтр ключей,
      проверка `flush`).
- [x] `composer.json`: Arris-пакеты (path-репозитории), `symfony/yaml`,
      `laravel/prompts`, `predis/predis`, PHP `^8.2`, PSR-4 `App\ → app/`.
- [x] Docker-файлы отсутствуют.
- [x] Статика в `public/assets`, старые корневые скрипты не переносились.

### Этап 1. Каркас, конфиг, роутер, Redis-слой — ВЫПОЛНЕНО
- [x] `public/index.php`: autoload → `App::boot()` → `startHttp()` →
      `AppRouter::init()` → `Routes::register()` → `dispatch()`.
- [x] Загрузчик `ralph.yaml`: `RALPH_CONFIG` → `ralph.yaml` в корне; дефолты в
      `App\App::getDefaultConfig()`; относительные пути от каталога конфига.
- [x] Ключи конфига: `auth.required`, `auth.sqlite_path`, `servers`, `separator`,
      `showEmptyNamespaceAsKey`, `hideEmptyDBs`, `faster`, `maxkeylen`,
      `count_elements_page`, `keys`, `scansize`, `scanmax`, `serialization`.
- [x] Сервисы: `RedisManager`, `RedisConnection`, `KeyService`, `Formatter`,
      `RedisPattern`; без глобалов.
- [x] Контроллеры всех маршрутов.

### Этап 2. Smarty-шаблоны — ВЫПОЛНЕНО
- [x] Arris Presenter: `templates/`, `cache/smarty`, layout с ассетами и CSRF.
- [x] Шаблоны страниц и partials по типам ключей, дерево, пагинация.
- [x] Inline-HTML вынесен из PHP в шаблоны.
- [x] JS (`index.js`, `frame.js`) адаптирован под новые URL/CSRF минимально.

### Этап 3. Аутентификация (Arris.Auth) — ВЫПОЛНЕНО
- [x] `AuthService`: PDO SQLite, идемпотентное применение
      `_database/schema_sqlite.sql`, `AuthConfig`, сессия/remember-me.
- [x] Middleware: CSRF на всех POST, `auth.required` / `/login` + `return`.
- [x] `/login` (email/password), `/logout`, `session_regenerate_id` внутри Auth.
- [x] Старая auth-логика апстрима не переносилась.
- [x] CSRF-токен + `hash_equals`.
- [x] `admin_register.php`: список (без аргументов), `--create` (Laravel
      Prompts), `--delete[=EMAIL]`, `--set-password[=EMAIL]`.

### Этап 4. Приёмка и документация — ВЫПОЛНЕНО (кроме PHPUnit)
- [ ] PHPUnit-тесты — отложены по решению (отдельный этап при необходимости).
- [x] Ручной чек-лист: дерево/фильтр/серверы и БД; view/edit/rename/delete/
      ttl/save/import/export/info/overview; типы string/hash/list/set/zset;
      логин/логаут, защита маршрутов, CSRF, открытый режим.
- [x] README: структура, конфиг, CLI, деплой без Docker, права.
- [x] Проверка изоляции: наружу отдаётся только `public/`.

## Открытые мелочи

- [ ] Сериализация через closures (`serialization`) невозможна в YAML — только
      при программном добавлении в конфиг.
- [ ] При необходимости — автотесты (PHPUnit) и проверка сборки `.deb` на
      чистом хосте.
