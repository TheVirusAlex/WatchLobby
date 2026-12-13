<?php

namespace App\Repository;

use App\Core\Database as db;

class StatisticsRepository{

    public function overview(): array{

        $sql = "SELECT COUNT(IF(is_deleted = 0, 1, NULL)) AS users,
                       COUNT(IF(is_deleted = 0 AND is_banned = 0 AND premium = 1 AND premium_date > UTC_TIMESTAMP(), 1, NULL)) AS premium,
                       COUNT(IF(is_deleted = 0 AND is_banned = 1, 1, NULL)) AS banned,
                       COUNT(IF(created_at >= UTC_DATE(), 1, NULL)) AS registrations_today,
                       (SELECT COUNT(*) FROM rooms WHERE is_deleted = 0) AS rooms,
                       (SELECT COUNT(*) FROM messages WHERE is_deleted = 0) AS messages
                FROM users";
        $stats = db::executeQuery($sql)->fetch();
        $stats += db::executeQuery("SELECT COUNT(*) AS reports, COUNT(IF(status = 'new', 1, NULL)) AS new_reports
                                   FROM reports WHERE is_deleted = 0")->fetch();
        $stats = array_map('intval', $stats);
        $stats['available'] = (new RoomRepository())->countAvailable();
        return $stats;
    }

    public function providers(): array{

        $counts = array_fill_keys(['direct', 'youtube', 'vk', 'drive'], 0);
        foreach(db::executeQuery('SELECT video_provider, COUNT(*) AS total FROM rooms WHERE is_deleted = 0 GROUP BY video_provider')->fetchAll() as $row){
            $counts[$row['video_provider']] = (int)$row['total'];
        }
        return $counts;
    }

    public function trends(): array{

        $result = [];
        $today = time();
        $empty = array_fill_keys(array_map(fn($n) => gmdate('Y-m-d', $today - $n * 86400), range(29, 0)), 0);
        foreach(['users', 'rooms', 'reports'] as $table){
            $days = $empty;
            $rows = db::executeQuery("SELECT DATE(created_at) AS day, COUNT(*) AS total FROM $table WHERE created_at >= UTC_DATE() - INTERVAL 29 DAY GROUP BY DATE(created_at)")->fetchAll();
            foreach($rows as $row){
                if(isset($days[$row['day']])) $days[$row['day']] = (int)$row['total'];
            }
            $result[$table] = $days;
        }
        return $result;
    }
}
