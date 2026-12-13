<?php

namespace App\Repository;

use App\Core\Database as db;

class RoomMemberRepository{

    private const FIELDS = "m.*, COALESCE(u.login, m.guest_name) AS login, u.avatar AS avatar, u.role AS global_role, u.is_banned AS user_banned, u.is_deleted AS user_deleted, (m.status = 'banned' AND (m.banned_until IS NULL OR m.banned_until > UTC_TIMESTAMP())) AS banned, (m.muted_until IS NOT NULL AND m.muted_until > UTC_TIMESTAMP()) AS muted";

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

        $sql = 'INSERT INTO room_members (room_id, user_id, guest_token_hash, guest_name, status) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = IF(inspection_only=1, VALUES(status), status), inspection_only=0';
        db::executeQuery($sql, [$roomId, $identity['user_id'], $identity['guest_token_hash'], $identity['guest_name'], $status]);
        return $this->find($roomId, $identity);

    }

    public function resetExpiredBan(int $id, bool $approval): void{

        $sql = "UPDATE room_members SET status = ?, banned_until = NULL WHERE id = ? AND status = 'banned' AND banned_until <= UTC_TIMESTAMP()";
        db::executeQuery($sql, [$approval ? 'pending' : 'approved', $id]);
    }

    public function pending(int $roomId): array{

        $sql = "SELECT m.id, COALESCE(u.login, m.guest_name) AS login, u.avatar AS avatar FROM room_members m LEFT JOIN users u ON u.id = m.user_id WHERE m.room_id = ? AND m.status = 'pending' AND m.inspection_only = 0 AND (m.user_id IS NULL OR (u.is_banned = 0 AND u.is_deleted = 0)) ORDER BY m.id LIMIT 100";
        return db::executeQuery($sql, [$roomId])->fetchAll();
    }

    public function moderate(int $roomId, int $id, string $action): bool{

        $change = match ($action){
            'approve' => "status = 'approved'",
            'mute' => 'muted_until = UTC_TIMESTAMP() + INTERVAL 5 MINUTE',
            'unmute' => 'muted_until = NULL',
            'ban' => "status = 'banned', banned_until = NULL",
            'tempban' => "status = 'banned', banned_until = UTC_TIMESTAMP() + INTERVAL 10 MINUTE",
            'unban' => "status = 'pending', banned_until = NULL",
            'moderator' => "role = 'moderator'",
            'member' => "role = 'member'",
            default => null
        };
        if($change === null) return false;

        $where = $action === 'approve' ? " AND status = 'pending'" : ($action === 'unban' ? " AND status = 'banned'" : '');
        db::executeQuery('UPDATE room_members SET ' . $change . ' WHERE room_id = ? AND id = ?' . $where, [$roomId, $id]);
        return true;

    }

    public function listBanned(int $roomId): array{

        $sql = "SELECT m.id, COALESCE(u.login, m.guest_name) AS login, u.avatar AS avatar FROM room_members m LEFT JOIN users u ON u.id = m.user_id WHERE m.room_id = ? AND m.status = 'banned' AND (m.banned_until IS NULL OR m.banned_until > UTC_TIMESTAMP()) ORDER BY m.id LIMIT 100";
        return db::executeQuery($sql, [$roomId])->fetchAll();
    }

    public function inspectionMember(int $roomId, array $identity): array{

        db::executeQuery("INSERT INTO room_members (room_id,user_id,status,inspection_only) VALUES (?,?,'pending',1) ON DUPLICATE KEY UPDATE id=id", [$roomId, $identity['user_id']]);
        return $this->find($roomId, $identity);
    }

    public function issueTicket(int $memberId, string $sessionHash, bool $inspection = false): string{

        $token = bin2hex(random_bytes(32));
        if(random_int(1, 50) === 1){
            db::executeQuery('DELETE FROM room_tickets WHERE expires_at <= UTC_TIMESTAMP() LIMIT 200');
            db::executeQuery('DELETE FROM room_socket_sessions WHERE expires_at <= UTC_TIMESTAMP() LIMIT 100');
        }
        $user = \App\Utils\AuthHelper::user();
        $userId = $user ? (int)$user['id'] : null;
        $version = $user ? (int)$user['auth_version'] : null;
        db::executeQuery('INSERT INTO room_socket_sessions (session_hash, expires_at, user_id, auth_version) VALUES (?, UTC_TIMESTAMP() + INTERVAL 12 HOUR, ?, ?) ON DUPLICATE KEY UPDATE expires_at = UTC_TIMESTAMP() + INTERVAL 12 HOUR, user_id = VALUES(user_id), auth_version = VALUES(auth_version)', [
            $sessionHash,
            $userId,
            $version
        ]);
        db::executeQuery('INSERT INTO room_tickets (token_hash, member_id, session_hash, expires_at, client_ip, inspection) VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL 60 SECOND, ?, ?)', [
            hash('sha256', $token),
            $memberId,
            $sessionHash,
            \App\Utils\Logger::ip(),
            (int)$inspection
        ]);
        return $token;

    }

    // Пары формирует сервер. Один запрос проверяет все вкладки комнаты, включая актуальную редакцию документов.
    public function activeMembers(int $roomId, array $sessions): array{

        $active = [];
        $verified = \App\Services\MailService::requiresVerification() ? ' AND u.email_verified_at IS NOT NULL' : '';
        $hashes = \App\Utils\Legal::hashes();

        foreach(array_chunk($sessions, 50, true) as $chunk){
            $rows = [];
            $params = [];
            foreach($chunk as $id => [$memberId, $hash]){
                $rows[] = 'SELECT ? AS connection_id, ? AS member_id, ? AS session_hash';
                array_push($params, $id, $memberId, $hash);
            }

            $sql = 'SELECT c.connection_id, ' . self::FIELDS . '
                    FROM (' . implode(' UNION ALL ', $rows) . ') c
                    JOIN room_members m ON m.id = c.member_id
                    JOIN room_socket_sessions s ON s.session_hash = CONVERT(c.session_hash USING ascii) COLLATE ascii_bin
                    LEFT JOIN users u ON u.id = m.user_id
                    WHERE m.room_id = ? AND s.expires_at > UTC_TIMESTAMP() AND s.user_id <=> m.user_id
                      AND (s.user_id IS NULL OR (u.id IS NOT NULL AND u.auth_version = s.auth_version' . $verified . "))
                      AND (SELECT COUNT(*) FROM legal_acceptances a
                           JOIN legal_documents d ON d.id = a.document_id
                           WHERE a.actor_key = CONVERT(IF(m.user_id IS NULL, CONCAT('g:', m.guest_token_hash), CONCAT('u:', m.user_id)) USING ascii) COLLATE ascii_bin
                             AND ((d.document_type = 'tos' AND d.content_hash = ?) OR
                                  (d.document_type = 'privacy' AND d.content_hash = ?))) = 2";

            array_push($params, $roomId, ...$hashes);
            foreach(db::executeQuery($sql, $params) as $member)
                $active[(int)$member['connection_id']] = $member;
        }

        return $active;
    }

    public function validSession(string $sessionHash): bool{

        $verified = \App\Services\MailService::requiresVerification() ? ' AND u.email_verified_at IS NOT NULL' : '';
        return (bool)db::executeQuery('SELECT 1 FROM room_socket_sessions s LEFT JOIN users u ON u.id = s.user_id WHERE s.session_hash = ? AND s.expires_at > UTC_TIMESTAMP() AND (s.user_id IS NULL OR (u.id IS NOT NULL AND u.is_deleted = 0 AND u.is_banned = 0 AND u.auth_version = s.auth_version' . $verified . '))', [$sessionHash])->fetchColumn();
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
            $ticket = db::executeQuery('SELECT member_id, session_hash, client_ip, inspection FROM room_tickets WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP() FOR UPDATE', [$hash])->fetch();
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
        return $member ? $member + [
            'session_hash' => $ticket['session_hash'],
            'client_ip' => $ticket['client_ip'],
            'inspection' => (bool)$ticket['inspection']
        ] : false;

    }
}
