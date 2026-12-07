<?php

namespace App\Repository;

use App\Core\Database as db;

class MessageRepository{

    public function create(array $member, string $text): array{

        $sql = 'INSERT INTO messages (room_id, user_id, guest_token_hash, guest_name, text) VALUES (?, ?, ?, ?, ?)';
        db::executeQuery($sql, [$member['room_id'], $member['user_id'], $member['guest_token_hash'], $member['guest_name'], $text]);
        return ['id' => db::lastInsertId(), 'login' => $member['login'], 'avatar' => $member['avatar'] ?? null, 'text' => $text];

    }

    public function history(int $roomId): array{

        $sql = 'SELECT m.id, COALESCE(u.login, m.guest_name) AS login, u.avatar AS avatar, m.text FROM messages m LEFT JOIN users u ON u.id = m.user_id WHERE m.room_id = ? AND m.is_deleted = 0 ORDER BY m.id DESC LIMIT 100';
        return array_reverse(db::executeQuery($sql, [$roomId])->fetchAll());

    }

    public function delete(int $roomId, int $id): void{
        db::executeQuery('UPDATE messages SET is_deleted = 1 WHERE room_id = ? AND id = ?', [$roomId, $id]);
    }

}
