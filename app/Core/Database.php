<?php

namespace App\Core;

use PDO;
use RuntimeException;

class Database{

    private static ?PDO $db = null;
    private static array $afterCommit = [];

    private static function pdo(): PDO{

        try{
            if(self::$db === null){
                $config = require __DIR__ . '/../../config/db.php';
                $port = $config['port'] ?? 3306;

                $dsn = "mysql:host={$config['host']};port={$port};dbname={$config['dbname']};charset={$config['charset']}";

                self::$db = new PDO($dsn, $config['user'], $config['password'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 5,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
                ]);
            }
        }catch(\Throwable $e){

            throw new \RuntimeException('Ошибка подключения к базе данных', 0, $e);

        }

        return self::$db;
    }

    // Имена таблиц и полей нельзя передавать через параметры PDO.
    private static $whitelist = [
        "users" => [
            "id",
            "login",
            "email",
            "password_hash",
            "role",
            "avatar",
            "is_banned",
            "is_deleted",
            "last_login",
            "created_at",
            "updated_at",
            "premium",
            "premium_date"
        ],
        "rooms" => [
            "id",
            "owner_id",
            "name",
            "description",
            "cover",
            "video_url",
            "video_provider",
            "video_position",
            "is_playing",
            "video_updated_at",
            "is_private",
            "requires_approval",
            "password_hash",
            "allow_guests",
            "max_participants",
            "premium_required",
            "is_banned",
            "ban_reason",
            "invite_token",
            "is_deleted",
            "created_at",
            "updated_at"
        ],

    ];

    public static function insertRow(string $table, array $columns, array $values): bool{

        self::logging($table, "insert");

        if(!self::validateTable($table, $columns) || count($columns) !== count($values))
            return false;

        $placeholders = array_map(fn($col) => ":$col", $columns);

        $sql = "INSERT INTO $table (" . implode(',', $columns) . ") VALUES (" . implode(',', $placeholders) . ")";

        $stmt = self::pdo()->prepare($sql);

        $params = array_combine($placeholders, $values);

        return $stmt->execute($params);
    }

    public static function updateRow(string $table, array $columns, array $values, string $whereColumn, mixed $whereValue): bool{

        self::logging($table, "update");

        if(!self::validateTable($table, $columns) || !self::validateTable($table, [$whereColumn]) || count($columns) !== count($values))
            return false;

        $setParts = array_map(fn($col) => "$col = :$col", $columns);

        $sql = "UPDATE $table SET " . implode(', ', $setParts) . " WHERE $whereColumn = :whereVal";
        $stmt = self::pdo()->prepare($sql);

        $params = array_combine(array_map(fn($col) => ":$col", $columns), $values);
        $params[':whereVal'] = $whereValue;

        return $stmt->execute($params);
    }

    public static function selectRow(string $table, string $keyColumn, mixed $keyValue): array|false{

        self::logging($table, "select");

        if(!self::validateTable($table, [$keyColumn]))
            return false;

        $sql = "SELECT * FROM $table WHERE $keyColumn = :value";
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute([':value' => $keyValue]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function selectWhere(string $table, array $conditions): array|false{

        self::logging($table, "selectWhere");

        if(!self::validateTable($table, array_keys($conditions))){
            return false;
        }

        $whereParts = [];
        foreach($conditions as $col => $val){
            $whereParts[] = "$col = :$col";
        }

        $sql = "SELECT * FROM $table WHERE " . implode(" AND ", $whereParts);
        $stmt = self::pdo()->prepare($sql);

        $params = [];
        foreach($conditions as $col => $val){
            $params[":$col"] = $val;
        }

        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);

    }

    public static function selectAll(string $table): array|false{

        self::logging($table, "selectAll");

        if(!self::validateTable($table, []))
            return false;

        $sql = "SELECT * FROM $table";
        $stmt = self::pdo()->query($sql);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function exists(string $table, string $column, mixed $value): bool{

        if(!self::validateTable($table, [$column])){
            return false;
        }

        $sql = "SELECT 1 FROM $table WHERE $column = :value LIMIT 1";

        $stmt = self::pdo()->prepare($sql);
        $stmt->execute([':value' => $value]);

        return (bool)$stmt->fetchColumn();
    }

    public static function getColumn(string $table, string $idColumn, mixed $idValue, string $column): mixed{

        if(!self::validateTable($table, [$idColumn, $column])){
            return null;
        }

        $sql = "SELECT $column FROM $table WHERE $idColumn = :id LIMIT 1";

        $stmt = self::pdo()->prepare($sql);

        $stmt->execute([':id' => $idValue]);

        $value = $stmt->fetchColumn();

        return $value === false ? null : $value;
    }

    public static function deleteRow(string $table, string $keyColumn, mixed $keyValue): bool{

        self::logging($table, "delete");

        if(!self::validateTable($table, [$keyColumn]))
            return false;

        $sql = "DELETE FROM $table WHERE $keyColumn = :value";
        $stmt = self::pdo()->prepare($sql);

        return $stmt->execute([':value' => $keyValue]);
    }

    //Принимает любой SQL запрос
    //При использовании метода не допускать пользовательский ввод в $sql
    public static function executeQuery(string $sql, array $params = []){

        self::logging("executeQuery", $sql);

        try{
            $stmt = self::pdo()->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        }catch(\Throwable $e){
            \App\Utils\Logger::exception($e, 'database');
            throw $e;
        }
    }

    public static function lastInsertId(): int{
        return (int)self::pdo()->lastInsertId();
    }

    public static function resetConnection(): void{

        self::$db = null;
        self::$afterCommit = [];
    }

    public static function beginTransaction(): void{
        self::pdo()->beginTransaction();
    }

    public static function afterCommit(callable $callback): void{

        if(self::pdo()->inTransaction()) self::$afterCommit[] = $callback;
        else $callback();
    }

    public static function commit(): void{

        self::pdo()->commit();
        $callbacks = self::$afterCommit;
        self::$afterCommit = [];
        foreach($callbacks as $callback) $callback();
    }

    public static function rollBack(): void{

        self::$afterCommit = [];
        if(self::pdo()->inTransaction()){
            self::pdo()->rollBack();
        }
    }

    private static function validateTable(string $table, array $columns): bool{

        if(!isset(self::$whitelist[$table])){
            return false;
        }

        foreach($columns as $col){
            if(!self::checkColumn($table, $col))
                return false;
        }

        return true;
    }

    private static function checkColumn(string $table, string $column): bool{

        if(!isset(self::$whitelist[$table]) || !in_array($column, self::$whitelist[$table], true)){
            return false;
        }

        return true;

    }

    private static function logging(string $table, string $type): void{
        if(getenv('WL_DB_DEBUG') === '1') \App\Utils\Logger::write('database', 'query', ['action' => 'execute']);
    }
}
