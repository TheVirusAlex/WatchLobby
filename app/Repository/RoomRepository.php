<?php

namespace App\Repository;

use App\Core\Database as db;

class RoomRepository{

    // premium_date — дата окончания в UTC. Заморозка вычисляется, а не снимает административный бан.
    private const PREMIUM = '(u.premium = 1 AND u.premium_date IS NOT NULL AND u.premium_date > UTC_TIMESTAMP())';
    private const FROZEN = '(NOT ' . self::PREMIUM . ' AND (r.premium_required = 1 OR (u.premium_date IS NOT NULL AND u.premium_date <= UTC_TIMESTAMP() AND r.created_at <= u.premium_date)))';
    private const FIELDS = 'r.*, u.login AS owner_login, u.is_banned AS owner_banned, u.is_deleted AS owner_deleted, ' . self::PREMIUM . ' AS owner_premium, ' . self::FROZEN . ' AS is_frozen';

    public function getRoom(int $id): array|false{

        $sql = 'SELECT ' . self::FIELDS . ' FROM rooms r JOIN users u ON u.id = r.owner_id WHERE r.id = ?';
        return db::executeQuery($sql, [$id])->fetch();

    }

    public function getTariff(int $id): array|false{

        $sql = 'SELECT u.id, u.is_banned, u.is_deleted, ' . self::PREMIUM . ' AS premium FROM users u WHERE u.id = ?';
        return db::executeQuery($sql, [$id])->fetch();

    }

    public function countRooms(int $ownerId): int{
        return (int)db::executeQuery('SELECT COUNT(*) FROM rooms WHERE owner_id = ? AND is_deleted = 0', [$ownerId])->fetchColumn();
    }

    public function create(int $ownerId, array $room): int{

        db::beginTransaction();

        try{
            $sql = 'SELECT u.id, u.is_banned, u.is_deleted, ' . self::PREMIUM . ' AS premium FROM users u WHERE u.id = ? FOR UPDATE';
            $user = db::executeQuery($sql, [$ownerId])->fetch();

            if(!$user || $user['is_banned'] || $user['is_deleted'])
                throw new \DomainException('Создание комнаты недоступно.');

            $premium = (bool)$user['premium'];

            if($this->countRooms($ownerId) >= ($premium ? 10 : 1))
                throw new \DomainException('Достигнут лимит комнат.');

            if((!$room['is_private'] && !$premium) || $room['max_participants'] > ($premium ? 10 : 3))
                throw new \DomainException('Настройки не соответствуют тарифу.');

            $room['owner_id'] = $ownerId;
            $room['premium_required'] = (int)$premium;
            $room['invite_token'] = bin2hex(random_bytes(32));

            if(!db::insertRow('rooms', array_keys($room), array_values($room)))
                throw new \RuntimeException('Не удалось создать комнату.');

            $id = db::lastInsertId();
            db::commit();
            return $id;

        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }

    }

    public function getOwnedRooms(int $ownerId): array{
        $sql = 'SELECT ' . self::FIELDS . ' FROM rooms r JOIN users u ON u.id = r.owner_id WHERE r.owner_id = ? AND r.is_deleted = 0 ORDER BY r.id DESC';
        return db::executeQuery($sql, [$ownerId])->fetchAll();
    }

    public function getPublicRooms(string $search): array{

        $search = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
        $sql = 'SELECT r.id, r.name, r.cover, r.max_participants FROM rooms r JOIN users u ON u.id = r.owner_id
                WHERE r.is_private = 0 AND r.is_deleted = 0 AND r.is_banned = 0 AND u.is_banned = 0 AND u.is_deleted = 0 AND ' . self::PREMIUM . " AND r.name LIKE ? ESCAPE '!' ORDER BY r.id DESC LIMIT 100";

        return db::executeQuery($sql, ['%' . $search . '%'])->fetchAll();

    }

    public function getAdminRooms(int $id = 0): array
    {
        $sql = 'SELECT ' . self::FIELDS . ' FROM rooms r JOIN users u ON u.id = r.owner_id';
        if ($id > 0) {
            return db::executeQuery($sql . ' WHERE r.id = ?', [$id])->fetchAll();
        }
        return db::executeQuery($sql . ' WHERE r.is_deleted = 0 ORDER BY r.id DESC LIMIT 200')->fetchAll();
    }

    public function countAvailable(): int
    {
        $sql = 'SELECT COUNT(*) FROM rooms r JOIN users u ON u.id = r.owner_id WHERE r.is_deleted = 0 AND r.is_banned = 0 AND u.is_banned = 0 AND u.is_deleted = 0 AND NOT ' . self::FROZEN . ' AND (r.is_private = 1 OR ' . self::PREMIUM . ')';
        return (int)db::executeQuery($sql)->fetchColumn();
    }

    // Общий метод удаления владельцем и администратором. Авторизацию проверяем в самом запросе.
    public function deleteRoom(int $id, int $actorId): bool{

        $sql = "UPDATE rooms r JOIN users u ON u.id = ? SET r.is_deleted = 1 WHERE r.id = ? AND r.is_deleted = 0 AND u.is_deleted = 0 AND u.is_banned = 0 AND (r.owner_id = u.id OR u.role = 'admin')";
        return db::executeQuery($sql, [$actorId, $id])->rowCount() > 0;

    }

    public function setBanned(int $id, int $actorId, bool $ban, ?string $reason): void{

        $sql = "UPDATE rooms r JOIN users u ON u.id = ? SET r.is_banned = ?, r.ban_reason = ? WHERE r.id = ? AND r.is_deleted = 0 AND u.role = 'admin' AND u.is_deleted = 0 AND u.is_banned = 0";
        db::executeQuery($sql, [$actorId, (int)$ban, $reason, $id]);

    }

    public function isAvailable(array $room): bool{
        return !$room['is_deleted'] && !$room['is_banned'] && !$room['is_frozen'] && !$room['owner_banned'] && !$room['owner_deleted'] && ($room['is_private'] || $room['owner_premium']);
    }

    public function saveVideoState(int $id, float $position, bool $playing): void{

        $sql = 'UPDATE rooms SET video_position = ?, is_playing = ?, video_updated_at = UTC_TIMESTAMP(3) WHERE id = ?';
        db::executeQuery($sql, [round(max(0, $position), 3), (int)$playing, $id]);

    }

    public function recoverVideoStates(): void{
        // После аварийного завершения не считаем время простоя временем просмотра.
        db::executeQuery('UPDATE rooms SET is_playing = 0, video_updated_at = UTC_TIMESTAMP(3) WHERE is_playing = 1');
    }

}
