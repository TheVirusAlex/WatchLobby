<?php

namespace App\Repository;

use App\Core\Database as db;

class UserRepository{

    public function userExists(int $id): bool{

        return db::exists("users", "id", $id);

    }

    public function loginExists(string $login): bool{

        return db::exists("users", "login", $login);

    }

    public function emailExists(string $email): bool{

        return db::exists("users", "email", $email);

    }

    public function create(string $login, string $email, string $password_hash){
        return db::insertRow("users", ["login", "email", "password_hash"], [$login, $email, $password_hash]);
    }

    public function getUserByLogin(string $login): array|false{

        return db::selectRow("users", "login", $login);

    }

    public function getUserByEmail(string $email): array|false{

        return db::selectRow("users", "email", $email);

    }

    public function sessionUser(int $id): array|false{

        $sql = 'SELECT id, login, avatar, role, auth_version, is_banned, is_deleted, email_verified_at, public_profile
                FROM users WHERE id = ?';
        return db::executeQuery($sql, [$id])->fetch();
    }

    public function getUserById(int $id): array|false{

        return db::selectRow("users", "id", $id);

    }

    public function getPublicProfileById(int $id): array|false{

        if(empty(\App\Utils\VideoSource::config()['public_profiles'])) return false;
        $sql = "SELECT id, login, avatar, created_at
                FROM users
                WHERE id = ? AND is_deleted = 0 AND is_banned = 0 AND public_profile = 1
                LIMIT 1";

        return db::executeQuery($sql, [$id])->fetch();
    }

    public function searchPublicUsers(string $search, int $limit = 30, ?int $excludeUserId = null): array{

        if(empty(\App\Utils\VideoSource::config()['public_profiles'])) return [];
        $limit = max(1, min($limit, 30));
        $escapedSearch = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
        $where = "login LIKE ? ESCAPE '!' AND is_deleted = 0 AND is_banned = 0 AND public_profile = 1";
        $params = ["%{$escapedSearch}%"];

        if($excludeUserId !== null){
            $where .= ' AND id <> ?';
            $params[] = $excludeUserId;
        }

        $sql = "SELECT id, login, avatar
                FROM users
                WHERE {$where}
                ORDER BY login
                LIMIT {$limit}";

        return db::executeQuery($sql, $params)->fetchAll();
    }

    public function updateLastLogin(int $id){
        return db::updateRow("users", ["last_login"], [gmdate('Y-m-d H:i:s')], "id", $id);
    }

    public function updateAvatar(int $id, string $avatar): bool{
        return db::updateRow("users", ["avatar"], [$avatar], "id", $id);
    }

    public function updateUserLogin(int $id, string $newLogin): bool{
        return db::updateRow("users", ["login"], [$newLogin], "id", $id);
    }

    public function rehash(int $id, string $previous, string $next): void{
        db::executeQuery('UPDATE users SET password_hash = ? WHERE id = ? AND BINARY password_hash = ?', [$next, $id, $previous]);
    }

    public function updateUserPassword(int $id, string $password_hash, int $expectedVersion, bool $verifyEmail = false): bool{

        $verification = $verifyEmail ? ', email_verified_at = COALESCE(email_verified_at, UTC_TIMESTAMP())' : '';
        $updated = db::executeQuery('UPDATE users SET password_hash = ?, auth_version = auth_version + 1' . $verification . ' WHERE id = ? AND auth_version = ? AND is_deleted = 0 AND is_banned = 0', [
            $password_hash,
            $id,
            $expectedVersion
        ])->rowCount() === 1;
        if($updated) db::executeQuery('DELETE FROM room_socket_sessions WHERE user_id = ?', [$id]);
        return $updated;
    }

    public function isDeleted(int $id): bool{
        return (bool)db::getColumn('users', 'id', $id, 'is_deleted');
    }

    public function isBanned(int $id): bool{
        return (bool)db::getColumn('users', 'id', $id, 'is_banned');
    }

    public function updateUserRole(int $id, string $role): bool{
        return (bool)db::executeQuery('UPDATE users SET role = ? WHERE id = ?', [$role, $id]);
    }

    public function updateUserBanned(int $id, bool $bannedStatus): bool{
        return (bool)db::executeQuery('UPDATE users SET is_banned = ? WHERE id = ?', [(int)$bannedStatus, $id]);
    }

    public function commit(){
        db::commit();
    }

    public function rollBack(){
        db::rollBack();
    }

    public function beginTransaction(){
        db::beginTransaction();
    }

    /*
      Сложный sql запрос, поэтому отправляется через метод executeQuery

      Метод для поиска пользователей по таблице, по параметрам
    */

    public function getUsersFiltered(string $search, string $filter, int $limit, int $offset): array{

        [$where, $params] = $this->buildUserWhere($search, $filter);

        $sql = "SELECT id, login, email, role, avatar, is_banned, is_deleted, premium, premium_date, email_verified_at, created_at
                FROM users
                {$where}
                ORDER BY id DESC
                LIMIT " . (int)$limit . " OFFSET " . (int)$offset;

        return db::executeQuery($sql, $params)->fetchAll();
    }

    public function countUsersFiltered(string $search, string $filter): int{

        [$where, $params] = $this->buildUserWhere($search, $filter);

        $sql = "SELECT COUNT(*) FROM users {$where}";

        return (int)db::executeQuery($sql, $params)->fetchColumn();
    }

    /**
     * Собирает WHERE и параметры для фильтра + поиска.
     */
    private function buildUserWhere(string $search, string $filter): array{

        $conditions = [];
        $params = [];

        switch($filter){
            case 'verified':
                $conditions[] = 'email_verified_at IS NOT NULL AND is_deleted = 0';
                break;

            case 'unverified':
                $conditions[] = 'email_verified_at IS NULL AND is_deleted = 0';
                break;

            case 'admins':
                $conditions[] = "role IN ('admin','sysadmin')";
                $conditions[] = "is_deleted = 0";
                break;

            case 'banned':
                $conditions[] = "is_banned = 1";
                $conditions[] = "is_deleted = 0";
                break;

            case 'deleted':
                $conditions[] = "is_deleted = 1";
                break;

            case 'all':
            default:
                $conditions[] = "is_deleted = 0";
        }

        // Поиск
        if($search !== ''){
            $conditions[] = ctype_digit($search)
                ? "(login LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!' OR id = ?)"
                : "(login LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
            $term = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $params[] = "%{$term}%";
            $params[] = "%{$term}%";
            if(ctype_digit($search)){
                $params[] = (int)$search;
            }
        }

        $where = "WHERE " . implode(" AND ", $conditions);

        return [$where, $params];
    }

    public function lockAdmin(int $id): array|false{
        return db::executeQuery('SELECT role, auth_version FROM users WHERE id = ? AND is_banned = 0 AND is_deleted = 0 FOR UPDATE', [$id])->fetch();
    }

    public function lockAccounts(int $actor, int $target): array{
        $sql = 'SELECT id, role, auth_version, is_deleted, is_banned, premium_date FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE';
        return array_column(db::executeQuery($sql, [$actor, $target])->fetchAll(), null, 'id');
    }

    public function softDelete(int $id): void{
        db::executeQuery('UPDATE users SET is_deleted = 1, public_profile = 0 WHERE id = ?', [$id]);
    }

    public function grantPremium(int $id, int $months): void{
        $sql = 'UPDATE users SET premium_date = DATE_ADD(IF(premium = 1 AND premium_date > UTC_TIMESTAMP(), premium_date, UTC_TIMESTAMP()), INTERVAL ' . $months . ' MONTH), premium = 1 WHERE id = ?';
        db::executeQuery($sql, [$id]);
    }

    public function removePremium(int $id): void{
        db::executeQuery('UPDATE users SET premium = 0, premium_date = UTC_TIMESTAMP() WHERE id = ?', [$id]);
    }

    public function revokeAuthorizations(int $id): void{
        db::executeQuery('UPDATE users SET auth_version = auth_version + 1 WHERE id = ?', [$id]);
        db::executeQuery('DELETE FROM room_socket_sessions WHERE user_id = ?', [$id]);
    }

    public function confirmEmail(int $id): void{
        db::executeQuery('UPDATE users SET email_verified_at = UTC_TIMESTAMP(), auth_version = auth_version + 1 WHERE id = ?', [$id]);
        db::executeQuery('DELETE FROM room_socket_sessions WHERE user_id = ?', [$id]);
    }

    public function getAdminUser(int $id): array{
        return db::executeQuery('SELECT id,login,email,role,avatar,is_banned,is_deleted,premium,premium_date,email_verified_at FROM users WHERE id = ?', [$id])->fetchAll();
    }

    public function updatePublicProfile(int $id, bool $enabled): void{
        db::executeQuery('UPDATE users SET public_profile = ?, public_profile_updated_at = UTC_TIMESTAMP() WHERE id = ?', [(int)$enabled, $id]);
    }

    public function getLogins(array $ids): array{
        if(!$ids) return [];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $users = db::executeQuery('SELECT id, login FROM users WHERE id IN (' . $placeholders . ')', array_values($ids))->fetchAll();
        return array_column($users, 'login', 'id');
    }

    public function banReportedUser(int $id): bool{
        db::executeQuery("UPDATE users SET is_banned = 1, auth_version = auth_version + 1 WHERE id = ? AND is_deleted = 0 AND role = 'user'", [$id]);
        db::executeQuery('DELETE FROM room_socket_sessions WHERE user_id = ? AND EXISTS (SELECT 1 FROM users WHERE id = ? AND is_banned = 1)', [$id, $id]);
        return (bool)db::executeQuery("SELECT 1 FROM users WHERE id = ? AND is_banned = 1 AND role = 'user'", [$id])->fetchColumn();
    }

    public function insertRegistration(array $data, bool $verified): int{
        db::executeQuery('INSERT INTO users (login,email,password_hash,email_verified_at) VALUES (?,?,?,' . ($verified ? 'UTC_TIMESTAMP()' : 'NULL') . ')', [
            $data['login'], $data['email'], $data['password_hash']
        ]);
        return db::lastInsertId();
    }
}
