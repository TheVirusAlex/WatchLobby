<?php

namespace App\Repository;

use App\Core\Database as db;


class UserRepository{



    public function userExists(int $id) : bool{

        return db::exists("users", "id", $id);

    }

    public function loginExists(string $login) : bool{

        return db::exists("users", "login", $login);

    }

    public function emailExists(string $email) : bool{

        return db::exists("users", "email", $email);

    }

    public function create(string $login, string $email, string $password_hash){
        return db::insertRow("users", ["login", "email", "password_hash"], [$login, $email, $password_hash]);
    }

    public function getUserByLogin(string $login) :array|false{

        return db::selectRow("users", "login", $login);

    }

    public function getUserByEmail(string $email) :array|false{

        return db::selectRow("users", "email", $email);

    }

    public function getUserById(int $id) : array|false{
        return db::selectRow("users", "id", $id);

    }

    public function getPublicProfileById(int $id) : array|false{
        $sql = "SELECT id, login, avatar, created_at
                FROM users
                WHERE id = ? AND is_deleted = 0 AND is_banned = 0
                LIMIT 1";

        return db::executeQuery($sql, [$id])->fetch();
    }

    public function searchPublicUsers(string $search, int $limit = 30, ?int $excludeUserId = null) : array{
        $limit = max(1, min($limit, 30));
        $escapedSearch = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
        $where = "login LIKE ? ESCAPE '!' AND is_deleted = 0 AND is_banned = 0";
        $params = ["%{$escapedSearch}%"];

        if ($excludeUserId !== null) {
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
        return db::updateRow("users", ["last_login"], [date('Y-m-d H:i:s')], "id", $id);
    }

    public function updateAvatar(int $id, string $avatar) : bool{
        return db::updateRow("users", ["avatar"], [$avatar], "id", $id);
    }

    public function updateUserLogin(int $id, string $newLogin) : bool{
        return db::updateRow("users", ["login"], [$newLogin], "id", $id);
    }

    public function updateUserPassword(int $id, string $password_hash) : bool{
        return db::updateRow("users", ["password_hash"], [$password_hash], "id", $id);
    }

    public function isDeleted(int $id) : bool{
        return (bool)db::getColumn('users', 'id', $id, 'is_deleted');
    }

    public function isBanned(int $id) : bool{
        return (bool)db::getColumn('users', 'id', $id, 'is_banned');
    }

    public function updateUserRole(int $id, string $role) : bool{
        return (bool)db::updateRow("users", ["role"], [$role], "id", $id);
    }

    public function updateUserBanned(int $id, bool $bannedStatus) : bool{
        return (bool)db::updateRow("users", ["is_banned"], [(int)$bannedStatus], "id", $id);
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
        
        $sql = "SELECT id, login, email, role, avatar, is_banned, is_deleted, created_at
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
        
        switch ($filter) {
            case 'admins':
                $conditions[] = "role = 'admin'";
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
        if ($search !== '') {
            $conditions[] = ctype_digit($search)
                ? "(login LIKE ? OR email LIKE ? OR id = ?)"
                : "(login LIKE ? OR email LIKE ?)";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            if (ctype_digit($search)) {
                $params[] = (int)$search;
            }
        }
        
        $where = "WHERE " . implode(" AND ", $conditions);
        
        return [$where, $params];
    }

    

    
}



?>