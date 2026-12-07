<?php

namespace App\Repository;

use App\Core\Database as db;

class ReportRepository
{
    public const REASONS = ['spam', 'abuse', 'content', 'copyright', 'other'];
    public const STATUSES = ['new', 'pending', 'reviewed', 'rejected'];

    public function create(array $identity, array $target, string $reason, string $description): void
    {
        if (!in_array($reason, self::REASONS, true) || !preg_match('/^.{1,2000}$/usD', $description)) {
            throw new \DomainException('Укажите причину и описание до 2000 символов.');
        }

        $actor = $identity['user_id'] !== null ? 'u:' . $identity['user_id'] : 'g:' . $identity['guest_token_hash'];
        $key = hash('sha256', $actor . ':' . $target['target_type'] . ':' . $target['target_id']);

        db::beginTransaction();
        try {
            db::executeQuery('INSERT INTO report_rate (actor_key, last_at) VALUES (?, NULL) ON DUPLICATE KEY UPDATE actor_key = actor_key', [$actor]);
            $last = db::executeQuery('SELECT last_at FROM report_rate WHERE actor_key = ? FOR UPDATE', [$actor])->fetchColumn();
            if ($last && strtotime($last . ' UTC') > time() - 60) {
                throw new \DomainException('Подождите минуту перед отправкой следующей жалобы.');
            }
            if (db::executeQuery("SELECT 1 FROM reports WHERE duplicate_key = ? AND status IN ('new','pending') LIMIT 1", [$key])->fetchColumn()) {
                throw new \DomainException('На этот объект уже отправлена жалоба.');
            }
            db::executeQuery('INSERT INTO reports (reporter_user_id, reporter_guest_hash, target_type, target_id, room_id, target_name, reason, description, duplicate_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $identity['user_id'], $identity['guest_token_hash'], $target['target_type'], $target['target_id'], $target['room_id'] ?: null, $target['target_name'], $reason, $description, $key
            ]);
            db::executeQuery('UPDATE report_rate SET last_at = UTC_TIMESTAMP() WHERE actor_key = ?', [$actor]);
            db::commit();
        } catch (\Throwable $e) {
            db::rollBack();
            throw $e;
        }
    }

    public function all(int $page): array
    {
        $offset = (max(1, min($page, 100000)) - 1) * 30;
        return db::executeQuery("SELECT r.*, u.login AS reporter_login FROM reports r LEFT JOIN users u ON u.id = r.reporter_user_id ORDER BY r.id DESC LIMIT 30 OFFSET $offset")->fetchAll();
    }

    public function review(int $id, int $admin, string $status, string $note, bool $banTarget = false): void
    {
        if (!in_array($status, self::STATUSES, true) || !preg_match('/^.{0,2000}$/usD', $note)) {
            throw new \DomainException('Недопустимый статус или комментарий.');
        }
        db::beginTransaction();
        try {
            if (!($report = db::executeQuery('SELECT * FROM reports WHERE id = ? FOR UPDATE', [$id])->fetch())) {
                throw new \DomainException('Жалоба не найдена.');
            }
            if ($banTarget) {
                if ($status !== 'reviewed' || $note === '') {
                    throw new \DomainException('Для блокировки подтвердите нарушение и укажите причину.');
                }
                $target = (int)$report['target_id'];
                if ($report['target_type'] === 'room') {
                    $roomRepository = new RoomRepository();
                    $room = $roomRepository->getRoom($target);
                    if (!$room || $room['is_deleted']) throw new \DomainException('Комната удалена.');
                    $roomRepository->setBanned($target, $admin, true, $note);
                } elseif ($report['target_type'] === 'user') {
                    if ($target === $admin) throw new \DomainException('Нельзя заблокировать свой аккаунт.');
                    db::executeQuery("UPDATE users SET is_banned = 1 WHERE id = ? AND is_deleted = 0 AND role <> 'admin'", [$target]);
                    if (!db::executeQuery("SELECT 1 FROM users WHERE id = ? AND is_banned = 1 AND role <> 'admin'", [$target])->fetchColumn()) {
                        throw new \DomainException('Пользователь недоступен для блокировки через жалобу.');
                    }
                } else {
                    $member = (new RoomMemberRepository())->get($target);
                    if (!$member || $member['user_id'] !== null || (int)$member['room_id'] !== (int)$report['room_id']) throw new \DomainException('Гость недоступен.');
                    (new RoomMemberRepository())->moderate((int)$report['room_id'], $target, 'ban');
                }
                self::audit($admin, 'report:ban', $report['target_type'], $target);
            }
            db::executeQuery('UPDATE reports SET status = ?, moderator_note = ?, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?', [$status, $note, $admin, $id]);
            self::audit($admin, 'report:' . $status, 'report', $id);
            db::commit();
        } catch (\Throwable $e) {
            db::rollBack();
            throw $e;
        }
    }

    public static function audit(int $admin, string $action, string $type, int $id): void
    {
        db::executeQuery('INSERT INTO admin_actions (admin_id, action, target_type, target_id) VALUES (?, ?, ?, ?)', [$admin, $action, $type, $id]);
    }
}
