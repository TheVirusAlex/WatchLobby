<?php

use App\Core\Database as db;
use App\Repository\RoomRepository;
use App\Repository\RoomMemberRepository;
use App\Repository\MessageRepository;
use Workerman\Worker;
use Workerman\Timer;

require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../config/websocket.php';

$worker = new Worker($config['listen']);
$worker->name = 'WatchLobby';
// Активные комнаты находятся в памяти одного процесса. Не увеличивать count без общего хранилища.
$worker->count = 1;
$worker->onWorkerStart = function($worker){
    $server = new \App\Services\RoomSocket();
    $server->start();
    $worker->onConnect = [$server, 'connect'];
    $worker->onMessage = [$server, 'message'];
    $worker->onClose = [$server, 'disconnect'];
    $worker->onWorkerStop = [$server, 'stop'];
    Timer::add(3, [$server, 'tick']);
};
$worker->onWebSocketConnect = function($connection, $request) use ($config){
    if(!in_array($request->header('origin'), $config['origins'], true))
        $connection->close();
};
Worker::runAll();
