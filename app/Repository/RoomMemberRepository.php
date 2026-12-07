<?php

namespace App\Repository;

use App\Core\Database as db;

class RoomMemberRepository{

    private const FIELDS = "m.*, COALESCE(u.login, m.guest_name) AS login, u.avatar AS avatar, u.is_banned AS user_banned, u.is_deleted AS user_deleted, (m.status = 'banned' AND (m.banned_until IS NULL OR m.banned_until > UTC_TIMESTAMP())) AS banned, (m.muted_until IS NOT NULL AND m.muted_until > UTC_TIMESTAMP()) AS muted";

    public function find(int $roomId, array $identity): array|false{

        $where = $identity['user_id'] !== null ? 'm.user_id = ?' : 'm.guest_token_hash = ?';
        $sql = 'SELECT ' . self::FIELDS . ' FROM room_members m LEFT JOIN users u ON u.id = m.user_id WHERE m.room_id = ? AND ' . $where;
        return db::executeQuery($sql, [$roomId, $identity['user_id'] ?? $identity['guest_token_hash']])->fetch();

    }

    public function get(int $id): array|false{
        $sql = 'SELECT ' . self::FIELDS . ' FROM room_members m LEFT JOIN users u ON u.id = m.user_id WHERE m.id = ?';
        return db::executeQuery($sql, [$id])->fetch();
    }

    public function join(int $roomId, array $identity, string $status): array{

        $sql = 'INSERT INTO room_members (room_id, user_id, guest_token_hash, guest_name, status) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id';
        db::executeQuery($sql, [$roomId, $identity['user_id'], $identity['guest_token_hash'], $identity['guest_name'], $status]);
        return $this->find($roomId, $identity);

    }

    public function resetExpiredBan(int $id, bool $approval): void{
        $sql = "UPDATE room_members SET status = ?, banned_until = NULL WHERE id = ? AND status = 'banned' AND banned_until <= UTC_TIMESTAMP()";
        db::executeQuery($sql, [$approval ? 'pending' : 'approved', $id]);
    }

    public function pending(int $roomId): array{
        $sql = "SELECT m.id, COALESCE(u.login, m.guest_name) AS login, u.avatar AS avatar FROM room_members m LEFT JOIN users u ON u.id = m.user_id WHERE m.room_id = ? AND m.status = 'pending' AND (m.user_id IS NULL OR (u.is_banned = 0 AND u.is_deleted = 0)) ORDER BY m.id LIMIT 100";
        return db::executeQuery($sql, [$roomId])->fetchAll();
    }

    public function moderate(int $roomId, int $id, string $action): void{

        $change = match($action){
            'approve' => "status = 'approved'",
            'mute' => 'muted_until = UTC_TIMESTAMP() + INTERVAL 5 MINUTE',
            'unmute' => 'muted_until = NULL',
            'ban' => "status = 'banned', banned_until = NULL",
            'tempban' => "status = 'banned', banned_until = UTC_TIMESTAMP() + INTERVAL 10 MINUTE",
            'unban' => "status = 'pending', banned_until = NULL",
            'moderator' => "role = 'moderator'",
            'member' => "role = 'member'",
            default => throw new \DomainException('Неизвестное действие.')
        };
        $where = $action === 'approve' ? " AND status = 'pending'" : ($action === 'unban' ? " AND status = 'banned'" : '');
        db::executeQuery('UPDATE room_members SET ' . $change . ' WHERE room_id = ? AND id = ?' . $where, [$roomId, $id]);

    }

    public function listBanned(int $roomId): array{
        $sql = "SELECT m.id, COALESCE(u.login, m.guest_name) AS login, u.avatar AS avatar FROM room_members m LEFT JOIN users u ON u.id = m.user_id WHERE m.room_id = ? AND m.status = 'banned' AND (m.banned_until IS NULL OR m.banned_until > UTC_TIMESTAMP()) ORDER BY m.id LIMIT 100";
        return db::executeQuery($sql, [$roomId])->fetchAll();
    }

    public function issueTicket(int $memberId, string $sessionHash): string{

        $token = bin2hex(random_bytes(32));
        db::executeQuery('DELETE FROM room_tickets WHERE expires_at <= UTC_TIMESTAMP()');
        db::executeQuery('DELETE FROM room_socket_sessions WHERE expires_at <= UTC_TIMESTAMP()');
        db::executeQuery('INSERT INTO room_socket_sessions (session_hash, expires_at) VALUES (?, UTC_TIMESTAMP() + INTERVAL 12 HOUR) ON DUPLICATE KEY UPDATE expires_at = UTC_TIMESTAMP() + INTERVAL 12 HOUR', [$sessionHash]);
        db::executeQuery('INSERT INTO room_tickets (token_hash, member_id, session_hash, expires_at) VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL 60 SECOND)', [hash('sha256', $token), $memberId, $sessionHash]);
        return $token;

    }

    public function validSession(string $sessionHash): bool{
        return (bool)db::executeQuery('SELECT 1 FROM room_socket_sessions WHERE session_hash = ? AND expires_at > UTC_TIMESTAMP()', [$sessionHash])->fetchColumn();
    }

    public function revokeSession(string $sessionHash): void{
        db::executeQuery('DELETE FROM room_socket_sessions WHERE session_hash = ?', [$sessionHash]);
    }

    public function consumeTicket(string $token): array|false{

        if(!preg_match('/^[a-f0-9]{64}$/D', $token))
            return false;

        $hash = hash('sha256', $token);
        db::beginTransaction();

        try{
            $ticket = db::executeQuery('SELECT member_id, session_hash FROM room_tickets WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP() FOR UPDATE', [$hash])->fetch();
            if($ticket)
                db::executeQuery('DELETE FROM room_tickets WHERE token_hash = ?', [$hash]);
            db::commit();
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }

        if(!$ticket || !$this->validSession($ticket['session_hash']))
            return false;
        $member = $this->get((int)$ticket['member_id']);
        return $member ? $member + ['session_hash' => $ticket['session_hash']] : false;

    }

}
