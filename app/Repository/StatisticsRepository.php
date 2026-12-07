<?php

namespace App\Repository;

use App\Core\Database as db;

class StatisticsRepository
{
    public function overview(): array
    {
        $queries = [
            'users' => 'SELECT COUNT(*) FROM users WHERE is_deleted = 0',
            'rooms' => 'SELECT COUNT(*) FROM rooms WHERE is_deleted = 0',
            'reports' => 'SELECT COUNT(*) FROM reports',
            'premium' => 'SELECT COUNT(*) FROM users WHERE is_deleted = 0 AND is_banned = 0 AND premium = 1 AND premium_date > UTC_TIMESTAMP()',
            'banned' => 'SELECT COUNT(*) FROM users WHERE is_banned = 1 AND is_deleted = 0',
            'registrations_today' => 'SELECT COUNT(*) FROM users WHERE created_at >= UTC_DATE()',
            'new_reports' => "SELECT COUNT(*) FROM reports WHERE status = 'new'",
            'messages' => 'SELECT COUNT(*) FROM messages WHERE is_deleted = 0',
        ];
        $stats = [];
        foreach ($queries as $name => $sql) {
            $stats[$name] = (int)db::executeQuery($sql)->fetchColumn();
        }
        $stats['available'] = (new RoomRepository())->countAvailable();
        return $stats;
    }

    public function providers(): array
    {
        $counts = array_fill_keys(['direct', 'youtube', 'vk', 'drive'], 0);
        foreach (db::executeQuery('SELECT video_provider, COUNT(*) AS total FROM rooms WHERE is_deleted = 0 GROUP BY video_provider')->fetchAll() as $row) {
            $counts[$row['video_provider']] = (int)$row['total'];
        }
        return $counts;
    }

    public function trends(): array
    {
        $result = [];
        foreach (['users', 'rooms', 'reports'] as $table) {
            $days = array_fill_keys(array_map(fn($n) => gmdate('Y-m-d', time() - $n * 86400), range(29, 0)), 0);
            $rows = db::executeQuery("SELECT DATE(created_at) AS day, COUNT(*) AS total FROM $table WHERE created_at >= UTC_DATE() - INTERVAL 29 DAY GROUP BY DATE(created_at)")->fetchAll();
            foreach ($rows as $row) {
                if (isset($days[$row['day']])) $days[$row['day']] = (int)$row['total'];
            }
            $result[$table] = $days;
        }
        return $result;
    }
}
