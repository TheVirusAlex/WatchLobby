<?php

use App\Services\RoomSocket;
use Workerman\Timer;
use Workerman\Worker;

require __DIR__ . '/../vendor/autoload.php';

$config = require __DIR__ . '/../config/websocket.php';
$worker = new Worker($config['listen']);
$worker->name = 'WatchLobby';

// Room state lives in one process. Do not increase count without shared storage.
$worker->count = 1;
$worker->onWorkerStart = function ($worker) {
    $server = new RoomSocket();
    $server->start();

    $worker->onConnect = [$server, 'connect'];
    $worker->onMessage = [$server, 'message'];
    $worker->onClose = [$server, 'disconnect'];
    $worker->onWorkerStop = [$server, 'stop'];

    Timer::add(3, [$server, 'tick']);
};

$worker->onWebSocketConnect = function ($connection, $request) use ($config) {
    if (!in_array($request->header('origin'), $config['origins'], true)) {
        $connection->close();
    }
};

Worker::runAll();
