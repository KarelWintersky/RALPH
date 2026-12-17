<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\BadRequestException;
use App\Redis\RedisConnection;
use App\Redis\RedisManager;
use App\Support\Formatter;
use App\Support\Url;
use Arris\Request;
use Predis\Response\ServerException;

final class EditController extends BaseController
{
    public function showForm(): void
    {
        $get = Request::import($_GET);
        $connection = $this->connectionFromRequest($get);

        $type = (string)($get('type')->raw() ?? '');
        $key = (string)($get('key')->raw() ?? '');
        $hkey = array_key_exists('hkey', $_GET) ? (string)$_GET['hkey'] : null;
        $index = array_key_exists('index', $_GET) ? (string)$_GET['index'] : null;
        $valueParam = array_key_exists('value', $_GET) ? (string)$_GET['value'] : null;
        $score = array_key_exists('score', $_GET) ? (string)$_GET['score'] : null;
        $raw = array_key_exists('raw', $_GET);

        $edit = $this->isEditMode($type, $key, $hkey, $index, $valueParam);

        if ($key !== '') {
            $connection->requireKeyInServerFilter($key);
        }

        $value = '';
        if ($edit) {
            $client = $connection->client();
            $value = match ($type) {
                'string' => (string)$client->get($key),
                'hash' => (string)$client->hGet($key, (string)$hkey),
                'list' => (string)$client->lIndex($key, (int)$index),
                'set', 'zset' => (string)$valueParam,
                default => '',
            };

            if ($type !== 'set' && $type !== 'zset') {
                $value = (string)$connection->encodeOrDecode('load', $key, $value, $raw);
            }
        }

        $this->renderForm(
            $connection,
            $get,
            $type !== '' ? $type : 'string',
            $key,
            is_scalar($hkey) ? (string)$hkey : '',
            is_scalar($index) ? (string)$index : '',
            is_scalar($score) ? (string)$score : '',
            $value,
            $edit,
            ''
        );
    }

    public function submit(): void
    {
        $get = Request::import($_GET);
        $post = Request::import($_POST);
        $connection = $this->connectionFromRequest($get);
        $charsetRaw = $connection->get('charset', false);
        $charset = is_string($charsetRaw) && $charsetRaw !== '' ? $charsetRaw : null;

        if (!array_key_exists('type', $_POST)
            || !array_key_exists('key', $_POST)
            || !array_key_exists('value', $_POST)) {
            throw new BadRequestException('Missing form data');
        }

        $type = (string)$_POST['type'];
        $keyRaw = (string)$_POST['key'];
        $valueRaw = (string)$_POST['value'];

        $maxKeyLen = (int)$this->app->getConfig('maxkeylen', 100);
        if (strlen($keyRaw) > $maxKeyLen) {
            throw new BadRequestException('ERROR: Your key is to long (max length is ' . $maxKeyLen . ')');
        }

        $edit = $this->isEditMode(
            $type,
            (string)($get('key')->raw() ?? ''),
            array_key_exists('hkey', $_GET) ? (string)$_GET['hkey'] : null,
            array_key_exists('index', $_GET) ? (string)$_GET['index'] : null,
            array_key_exists('value', $_GET) ? (string)$_GET['value'] : null
        );

        $key = Formatter::input($keyRaw, $charset);
        $connection->requireKeyInServerFilter($key);

        $value = Formatter::input($valueRaw, $charset);
        $value = $connection->encodeOrDecode('save', $key, $value);
        if ($value === false || $value === null) {
            throw new BadRequestException('ERROR: could not encode value');
        }

        $client = $connection->client();

        $hkeyRaw = $post('hkey')->raw();
        $indexRaw = $post('index')->raw();
        $scoreRaw = $post('score')->raw();
        $oldValueRaw = $post('oldvalue')->raw();

        try {
            switch ($type) {
                case 'string':
                    $client->set($key, $value);
                    break;

                case 'hash':
                    $newHkeyRaw = $hkeyRaw === null ? '' : (string)$hkeyRaw;
                    if (strlen($newHkeyRaw) > $maxKeyLen) {
                        throw new BadRequestException('ERROR: Your hash key is to long (max length is ' . $maxKeyLen . ')');
                    }

                    $newHkey = Formatter::input($newHkeyRaw, $charset);
                    $oldGetHkey = (string)($get('hkey')->raw() ?? '');
                    if ($edit && !$client->hExists($key, $newHkey)) {
                        $client->hDel($key, Formatter::input($oldGetHkey, $charset));
                    }
                    $client->hSet($key, $newHkey, $value);
                    break;

                case 'list':
                    $size = (int)$client->lLen($key);
                    $indexStr = $indexRaw === null ? '' : trim((string)$indexRaw);

                    if ($indexStr === '' || ((string)$size === $indexStr)) {
                        $client->rPush($key, $value);
                    } elseif ($indexStr === '-1') {
                        $client->lPush($key, $value);
                    } elseif (preg_match('/^\d+$/', $indexStr) === 1 && (int)$indexStr >= 0 && (int)$indexStr < $size) {
                        $client->lSet($key, (int)$indexStr, $value);
                    } else {
                        throw new BadRequestException('ERROR: Out of bounds index');
                    }
                    break;

                case 'set':
                    $oldRaw = $oldValueRaw === null ? '' : (string)$oldValueRaw;
                    if ($valueRaw !== $oldRaw) {
                        $oldStored = $connection->encodeOrDecode('save', $key, Formatter::input($oldRaw, $charset));
                        if ($oldStored === false || $oldStored === null) {
                            throw new BadRequestException('ERROR: could not encode value');
                        }
                        $client->sRem($key, (string)$oldStored);
                        $client->sAdd($key, $value);
                    }
                    break;

                case 'zset':
                    $scoreStr = $scoreRaw === null ? '' : trim((string)$scoreRaw);
                    if ($scoreStr === '' || !is_numeric($scoreStr)) {
                        throw new BadRequestException('Score must be numeric');
                    }
                    $oldRaw = $oldValueRaw === null ? '' : (string)$oldValueRaw;
                    $oldStored = $connection->encodeOrDecode('save', $key, Formatter::input($oldRaw, $charset));
                    if ($oldStored === false || $oldStored === null) {
                        throw new BadRequestException('ERROR: could not encode value');
                    }
                    $client->zRem($key, (string)$oldStored);
                    $client->zAdd($key, $scoreStr, $value);
                    break;
            }
        } catch (ServerException $e) {
            $this->renderForm(
                $connection,
                $get,
                $type,
                $keyRaw,
                $hkeyRaw === null ? '' : (string)$hkeyRaw,
                $indexRaw === null ? '' : (string)$indexRaw,
                $scoreRaw === null ? '' : (string)$scoreRaw,
                $valueRaw,
                $edit,
                $e->getMessage()
            );
            return;
        }

        $this->renderTopRedirect(Url::route('/', [
            's' => $connection->id(),
            'd' => $connection->db(),
            'frame' => 'view',
            'key' => $keyRaw,
        ]));
    }

    private function connectionFromRequest(Request $request): RedisConnection
    {
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($request('s')->raw());

        return $manager->connectionForRequest(
            (string)$serverIndex,
            $request('d')->raw(),
            $request('filter')->raw()
        );
    }

    private function isEditMode(string $type, string $key, mixed $hkey, mixed $index, mixed $value): bool
    {
        if ($key === '' || $type === '') {
            return false;
        }

        return $type === 'string'
            || ($type === 'hash' && $hkey !== null)
            || ($type === 'list' && $index !== null)
            || (($type === 'set' || $type === 'zset') && $value !== null);
    }

    private function renderForm(
        RedisConnection $connection,
        Request $get,
        string $type,
        string $key,
        string $hkey,
        string $index,
        string $score,
        string $value,
        bool $edit,
        string $error
    ): void {
        $charsetRaw = $connection->get('charset', false);
        $charset = is_string($charsetRaw) && $charsetRaw !== '' ? $charsetRaw : null;

        $actionParams = [
            's' => $connection->id(),
            'd' => $connection->db(),
        ];
        $filter = $get('filter')->raw();
        if (is_string($filter) && $filter !== '') {
            $actionParams['filter'] = $filter;
        }

        $valueHtml = Formatter::html($value, $charset);

        $this->renderPage('pages/edit.tpl', [
            'title' => $edit ? 'Edit' : 'Add',
            'page_title' => ($edit ? 'Edit' : 'Add') . ' - ' . $this->app->getConfig('app.name', 'RALPH'),
            'edit' => $edit,
            'action_url' => Url::route('/edit', $actionParams),
            'type' => $type,
            'key_html' => Formatter::html($key, $charset),
            'hkey_html' => Formatter::html($hkey, $charset),
            'index_value' => $index,
            'score_value' => $score,
            'value_html' => $valueHtml,
            'oldvalue_html' => $valueHtml,
            'error' => $error,
        ], ['frame'], ['frame']);
    }
}
