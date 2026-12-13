<?php

namespace App\Repository;

use App\Core\Database as db;

class ReportRepository{

    public const REASONS = ['spam', 'abuse', 'content', 'copyright', 'other'];

    public const STATUSES = ['new', 'pending', 'reviewed', 'rejected'];

    public function all(int $page): array{

        $offset = (max(1, min($page, 100000)) - 1) * 30;
        return db::executeQuery("SELECT r.*, u.login AS reporter_login FROM reports r LEFT JOIN users u ON u.id = r.reporter_user_id WHERE r.is_deleted = 0 ORDER BY r.id DESC LIMIT 30 OFFSET $offset")->fetchAll();
    }

    public static function audit(int $admin, string $action, string $type, int $id): void{

        db::executeQuery('INSERT INTO admin_actions (admin_id, action, target_type, target_id) VALUES (?, ?, ?, ?)', [
            $admin,
            $action,
            $type,
            $id
        ]);
        db::afterCommit(static fn() => \App\Utils\Logger::write('admin', 'audit', [
            'admin_id' => $admin,
            'user_id' => $admin,
            'action' => $action,
            'target_type' => $type,
            'target_id' => $id
        ]));
    }

    public function lockRate(string $actor): mixed{
        db::executeQuery('INSERT INTO report_rate (actor_key, last_at) VALUES (?, NULL) ON DUPLICATE KEY UPDATE actor_key = actor_key', [$actor]);
        return db::executeQuery('SELECT last_at FROM report_rate WHERE actor_key = ? FOR UPDATE', [$actor])->fetchColumn();
    }

    public function hasOpenReport(string $key): bool{
        return (bool)db::executeQuery("SELECT 1 FROM reports WHERE duplicate_key = ? AND is_deleted = 0 AND status IN ('new','pending') LIMIT 1", [$key])->fetchColumn();
    }

    public function insertReport(array $identity, array $target, string $reason, string $description, string $key): int{
        db::executeQuery('INSERT INTO reports (reporter_user_id, reporter_guest_hash, target_type, target_id, room_id, target_name, reason, description, duplicate_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $identity['user_id'], $identity['guest_token_hash'], $target['target_type'], $target['target_id'], $target['room_id'] ?: null, $target['target_name'], $reason, $description, $key
        ]);
        return db::lastInsertId();
    }

    public function touchRate(string $actor): void{
        db::executeQuery('UPDATE report_rate SET last_at = UTC_TIMESTAMP() WHERE actor_key = ?', [$actor]);
    }

    public function lockReport(int $id): array|false{
        return db::executeQuery('SELECT * FROM reports WHERE id = ? AND is_deleted = 0 FOR UPDATE', [$id])->fetch();
    }

    public function updateReview(int $id, int $admin, string $status, string $note): void{
        db::executeQuery('UPDATE reports SET status = ?, moderator_note = ?, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?', [$status, $note, $admin, $id]);
    }

    public function softDelete(int $id): bool{
        return db::executeQuery('UPDATE reports SET is_deleted = 1 WHERE id = ? AND is_deleted = 0', [$id])->rowCount() > 0;
    }
}
