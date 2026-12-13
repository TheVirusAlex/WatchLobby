<?php

use App\Services\RoomSocket;
use Workerman\Timer;
use Workerman\Worker;

if(PHP_SAPI !== 'cli') exit(1);

require __DIR__ . '/../vendor/autoload.php';

ini_set('zend.exception_ignore_args', '1');
umask(0027);
$runtime = dirname(__DIR__) . '/logs/websocket';
if(!is_dir($runtime) && !mkdir($runtime, 0750, true) && !is_dir($runtime))
    throw new RuntimeException('WebSocket runtime directory is unavailable.');

Worker::$pidFile = $runtime . '/worker.pid';
Worker::$statusFile = $runtime . '/worker.status';
Worker::$logFile = $runtime . '/workerman.log';

$config = require __DIR__ . '/../config/websocket.php';
$worker = new Worker($config['listen']);
$worker->name = 'WatchLobby';

// Состояние комнат хранится в одном процессе. Не увеличивать число процессов без общего хранилища.
$worker->count = 1;
$worker->onWorkerStart = function ($worker){
    $server = new RoomSocket();
    $server->start();

    $worker->onConnect = [$server, 'connect'];
    $worker->onMessage = [$server, 'message'];
    $worker->onClose = [$server, 'disconnect'];
    $worker->onWorkerStop = [$server, 'stop'];

    Timer::add(3, [$server, 'tick']);
};

$worker->onWebSocketConnect = function ($connection, $request) use ($config){
    if(!in_array($request->header('origin'), $config['origins'], true)){
        \App\Utils\Logger::write('security', 'socket_origin_denied');
        $connection->close();
    }
};

Worker::runAll();
