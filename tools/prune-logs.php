<?php
if(PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/Utils/Logger.php';
$days = max(1, min(365, (int)(getenv('WL_LOG_RETENTION_DAYS') ?: 30)));
$cutoff = gmdate('Y-m-d', time() - $days * 86400);
foreach(\App\Utils\Logger::CHANNELS as $channel){
    foreach(glob(dirname(__DIR__) . '/logs/' . $channel . '/*.jsonl') ?: [] as $path){
        if(!is_link($path) && preg_match('/^(\d{4}-\d{2}-\d{2})\.jsonl$/D', basename($path), $match) && $match[1] < $cutoff){
            if(!unlink($path)) \App\Utils\Logger::write('system', 'prune_failed', ['action' => $channel]);
        }
    }
}
\App\Utils\Logger::write('system', 'prune_completed');
