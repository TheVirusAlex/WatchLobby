<?php

use App\Core\Database as db;

require __DIR__ . '/../vendor/autoload.php';

if(PHP_SAPI !== 'cli') exit(1);

(new \App\Repository\VerificationRepository())->prune();

db::executeQuery('DELETE FROM room_tickets WHERE expires_at <= UTC_TIMESTAMP()');
db::executeQuery('DELETE FROM room_socket_sessions WHERE expires_at <= UTC_TIMESTAMP()');
db::executeQuery('DELETE FROM report_rate WHERE last_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');

foreach(['avatars/temp', 'room-covers/temp'] as $path){
    $dir = __DIR__ . '/../public/uploads/' . $path;
    if(is_link($dir) || is_link(dirname($dir)) || is_link(dirname($dir, 2)) || !is_dir($dir)) continue;
    foreach(new DirectoryIterator($dir) as $file){
        if($file->isFile() && !$file->isLink() && $file->getMTime() < time() - 3600){
            unlink($file->getPathname());
        }
    }
}

echo "Expired technical records and temporary images cleaned.\n";
