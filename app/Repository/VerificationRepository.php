<?php

namespace App\Repository;

use App\Core\Database as db;

final class VerificationRepository{

    // Независимые от SMTP лимиты для форм. В БД попадают только ключи корзин.
    public static function allow(array $buckets): bool{

        db::beginTransaction();
        try{
            $allowed = (new self())->rate($buckets);
            db::commit();
            return $allowed;
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
    }


    public function rate(array $buckets): bool{

        ksort($buckets);
        $allowed = true;
        $rows = [];
        foreach($buckets as $key => [$limit, $seconds]){

            db::executeQuery('INSERT INTO email_rate_limits (bucket, hits, expires_at) VALUES (?, 0, TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP())) ON DUPLICATE KEY UPDATE bucket = bucket', [$key, $seconds]);
            $row = db::executeQuery('SELECT hits, expires_at <= UTC_TIMESTAMP() AS expired FROM email_rate_limits WHERE bucket = ? FOR UPDATE', [$key])->fetch();

            $rows[$key] = $row;

            if(!(bool)$row['expired'] && (int)$row['hits'] >= $limit) 
                $allowed = false;

        }
        if(!$allowed) 
            return false;

        foreach($buckets as $key => [$limit, $seconds]){

            if((bool)$rows[$key]['expired']){
                db::executeQuery('UPDATE email_rate_limits SET hits = 1, expires_at = TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP()) WHERE bucket = ?', [$seconds, $key]);
            }else{
                db::executeQuery('UPDATE email_rate_limits SET hits = hits + 1 WHERE bucket = ?', [$key]);
            }

        }

        return true;
    }

    public function lock(string $flowHash): array|false{
        return db::executeQuery('SELECT *, expires_at > UTC_TIMESTAMP() AS valid, TIMESTAMPDIFF(SECOND, created_at, UTC_TIMESTAMP()) AS age FROM email_verifications WHERE flow_hash = ? FOR UPDATE', [$flowHash])->fetch();
    }

    public function registrationAvailable(string $email, string $login, bool $lock = false): bool{

        $suffix = $lock ? ' FOR UPDATE' : '';

        $emailTaken = db::executeQuery('SELECT id FROM users WHERE email = ?' . $suffix, [$email])->fetchColumn();
        $loginTaken = db::executeQuery('SELECT id FROM users WHERE login = ?' . $suffix, [$login])->fetchColumn();

        return $emailTaken === false && $loginTaken === false;
    }

    public function store(string $flowHash, string $purpose, string $email, ?int $userId, ?int $version, string $hash, int $ttl, string $payload, ?string $registrationLogin): void{

        db::executeQuery('INSERT INTO email_verifications (flow_hash,purpose,email,user_id,auth_version,code_hash,attempts,created_at,expires_at,used_at,registration_login) VALUES (?,?,?,?,?,?,0,UTC_TIMESTAMP(),TIMESTAMPADD(SECOND,?,UTC_TIMESTAMP()),NULL,?) ON DUPLICATE KEY UPDATE purpose=VALUES(purpose), email=VALUES(email), user_id=VALUES(user_id), auth_version=VALUES(auth_version), code_hash=VALUES(code_hash), attempts=0, created_at=UTC_TIMESTAMP(), expires_at=VALUES(expires_at), used_at=NULL, registration_login=VALUES(registration_login)', [
            $flowHash,
            $purpose,
            $email,
            $userId,
            $version,
            $hash,
            $ttl,
            $registrationLogin
        ]);

        db::executeQuery('DELETE FROM email_outbox WHERE flow_hash = ?', [$flowHash]);
        db::executeQuery('INSERT INTO email_outbox (flow_hash,code_hash,payload) VALUES (?,?,?)', [$flowHash, $hash, $payload]);
    }

    public function attempt(string $flowHash): void{
        db::executeQuery('UPDATE email_verifications SET attempts = attempts + 1 WHERE flow_hash = ?', [$flowHash]);
    }

    public function consume(string $flowHash): void{

        db::executeQuery('UPDATE email_verifications SET used_at = UTC_TIMESTAMP() WHERE flow_hash = ?', [$flowHash]);
        db::executeQuery('DELETE FROM email_outbox WHERE flow_hash = ?', [$flowHash]);
    }

    public function userByEmail(string $email): array|false{

        return db::executeQuery('SELECT id,email,auth_version,email_verified_at FROM users WHERE email = ? AND is_banned = 0 AND is_deleted = 0 LIMIT 1', [$email])->fetch();
    }

    public function lockUser(int $id): array|false{
        return db::executeQuery('SELECT * FROM users WHERE id = ? AND is_deleted = 0 AND is_banned = 0 FOR UPDATE', [$id])->fetch();
    }

    public function nextJob(): array|false{


        db::beginTransaction();

        try{

            $job = db::executeQuery('SELECT * FROM email_outbox ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED')->fetch();

            if($job){
                db::executeQuery('DELETE FROM email_outbox WHERE id = ?', [$job['id']]);
            }
            db::commit();

            return $job;

        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
    }


    public function delivery(array $job, int $attemptLimit): array|false{

        $row = $this->lock($job['flow_hash']);

        if(!$row || !hash_equals($row['code_hash'], $job['code_hash']) || $row['used_at'] !== null || !(bool)$row['valid'] || (int)$row['attempts'] >= $attemptLimit) 
            return false;

        if($row['purpose'] === 'register'){

            if(!is_string($row['registration_login']) || !$this->registrationAvailable($row['email'], $row['registration_login'], true))
                return false;

        }else{

            if(!$row['user_id']) 
                return false;

            $user = $this->lockUser((int)$row['user_id']);

            if(!$user || $user['email'] !== $row['email'] || (int)$user['auth_version'] !== (int)$row['auth_version'] || ($row['purpose'] === 'legacy' && !empty($user['email_verified_at']))) 
                return false;
        }
 
        $fresh = $this->lock($job['flow_hash']);
        return $fresh && (bool)$fresh['valid'] ? $fresh : false;
    }

    public function prune(): void{

        db::executeQuery('DELETE FROM email_outbox WHERE created_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
        db::executeQuery('DELETE FROM email_verifications WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
        db::executeQuery('DELETE FROM email_rate_limits WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
    }

    public function pruneRateBatch(): void{
        db::executeQuery('DELETE FROM email_rate_limits WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 1 DAY LIMIT 100');
    }
}
