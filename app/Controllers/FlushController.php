<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\ForbiddenException;
use App\Redis\RedisManager;
use Arris\Request;

final class FlushController extends BaseController
{
    public function flush(): void
    {
        $get = Request::import($_GET);
        $manager = new RedisManager($this->app);
        $serverIndex = $manager->resolveServerIndex($get('s')->raw());
        $connection = $manager->connectionForRequest(
            (string)$serverIndex,
            $get('d')->raw(),
            $get('filter')->raw()
        );

        if (!$connection->canFlush()) {
            throw new ForbiddenException('Flushing is disabled or the server has a key filter.');
        }

        $connection->client()->flushdb();
        $this->plainText('');
    }
}
