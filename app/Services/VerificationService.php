<?php

namespace App\Services;

use App\Core\Database as db;
use App\Repository\VerificationRepository;
use App\Repository\UserRepository;
use App\Utils\Logger;
use App\Utils\Legal;

final class VerificationService{

    private VerificationRepository $repository;

    public function __construct(){
        $this->repository = new VerificationRepository();
    }

    public static function email(mixed $value): ?string{

        if(!is_string($value)){
            return null;
        }
        $email = trim($value);
        if(strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return null;
        // Регистр домена не важен; локальную часть адреса сохраняем для доставки.
        $at = strrpos($email, '@');
        return substr($email, 0, $at + 1) . strtolower(substr($email, $at + 1));
    }

    public static function flow(string $purpose, array $data = []): array{
        return [
            'id' => bin2hex(random_bytes(32)),
            'purpose' => $purpose,
            'expires' => time() + MailService::limit('flow_ttl')
        ] + $data;
    }

    public static function current(): ?array{

        $flow = $_SESSION['email_flow'] ?? null;
        if(!is_array($flow) || ($flow['expires'] ?? 0) <= time()){
            unset($_SESSION['email_flow']);
            return null;
        }
        return $flow;
    }

    public static function cancelCurrent(): void{

        $flow = $_SESSION['email_flow'] ?? null;
        if(is_array($flow) && is_string($flow['id'] ?? null)){
            db::beginTransaction();
            try{
                (new VerificationRepository())->consume(self::flowHash($flow));
                db::commit();
            }catch(\Throwable $e){
                db::rollBack();
                throw $e;
            }
        }
        unset($_SESSION['email_flow']);
    }

    private static function flowHash(array $flow): string{
        return hash('sha256', $flow['id']);
    }

    public static function codeHash(string $flowHash, string $purpose, string $email, string $code): string{
        return hash_hmac('sha256', $flowHash . "\0" . $purpose . "\0" . $email . "\0" . $code, MailService::key('code'));
    }

    private static function bucket(string $key): string{
        return hash_hmac('sha256', $key, MailService::key('rate'));
    }

    public static function ipKey(): string{

        $address = Logger::ip();
        $packed = $address ? inet_pton($address) : false;
        if($packed === false) return 'unknown';
        // Группируем IPv6 по /64 и нормализуем вложенные IPv4-адреса.
        if(strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff"){
            $packed = substr($packed, 12);
        }
        return bin2hex(strlen($packed) === 16 ? substr($packed, 0, 8) : $packed);
    }

    private function sendLimits(string $email): array{

        $email = strtolower($email);
        return [
            self::bucket('send:email:' . $email) => [MailService::limit('send_email_hour'), 3600],
            self::bucket('send:cooldown:' . $email) => [1, MailService::limit('resend_interval')],
        ];
    }

    private function verifyLimits(string $email): array{

        return [
            self::bucket('verify:email:' . strtolower($email)) => [MailService::limit('verify_email_hour'), 3600],
        ];
    }

    public function request(array $flow, string $email): bool{

        $purpose = $flow['purpose'];
        // При регистрации и подтверждении старого аккаунта игнорируем email из запроса.
        if($purpose !== 'reset') $email = $flow['email'];
        if(!MailService::enabled() || !self::email($email) || ($flow['expires'] ?? 0) <= time() || !in_array($purpose, [
            'register',
            'legacy',
            'reset'
        ], true)){
            return false;
        }
        $flowHash = self::flowHash($flow);
        db::beginTransaction();
        try{
            if(!$this->repository->rate([self::bucket('send:ip:' . self::ipKey()) => [MailService::limit('send_ip_hour'), 3600]])){
                db::commit();
                Logger::write('security', 'email_rate_limited', ['action' => $purpose]);
                return false;
            }
            $previous = $this->repository->lock($flowHash);
            if($purpose === 'register' && (!hash_equals(Legal::revision(), $flow['legal_revision']) || !$this->repository->registrationAvailable($email, $flow['login'], true))){
                $this->repository->consume($flowHash);
                db::commit();
                return false;
            }
            // Для неизвестных адресов восстановления выполняем те же операции БД и создаём зашифрованную запись очереди.
            $user = $purpose === 'reset' ? $this->repository->userByEmail($email) : false;
            if($purpose === 'reset' && $user && strcasecmp($user['email'], $email) !== 0) $user = false;
            if($purpose === 'legacy'){
                $user = $this->repository->lockUser((int)$flow['user_id']);
                if(!$user
                    || (int)$user['auth_version'] !== (int)$flow['auth_version']
                    || $user['email'] !== $flow['email']
                    || !empty($user['email_verified_at'])){
                    db::commit();
                    return false;
                }
            }
            $deliveryEmail = $user ? $user['email'] : $email;
            $global = [
                self::bucket('send:global:hour') => [MailService::limit('send_global_hour'), 3600],
                self::bucket('send:global:day') => [MailService::limit('send_global_day'), 86400]
            ];
            if(($previous && (int)$previous['age'] < MailService::limit('resend_interval'))
                || !$this->repository->rate($this->sendLimits($deliveryEmail))
                || !$this->repository->rate($global)){
                db::commit();
                Logger::write('security', 'email_rate_limited', ['action' => $purpose]);
                return false;
            }
            do{
                $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $hash = self::codeHash($flowHash, $purpose, $deliveryEmail, $code);
            } while($previous && hash_equals($previous['code_hash'], $hash));
            $payload = MailService::seal($code, $flowHash . $hash);
            $ttl = min(MailService::limit('code_ttl'), $flow['expires'] - time());
            if($ttl <= 0){
                db::commit();
                return false;
            }
            $this->repository->store(
                $flowHash, $purpose, $deliveryEmail,
                $user ? (int)$user['id'] : null,
                $user ? (int)$user['auth_version'] : null,
                $hash, $ttl, $payload,
                $purpose === 'register' ? $flow['login'] : null
            );
            db::commit();
            Logger::write('auth', 'email_code_requested', ['action' => $purpose]);
            return true;
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
    }

    // Проверка и погашение кода выполняются атомарно с изменением состояния аккаунта.
    public function verify(array $flow, string $code): array|false{

        if(!MailService::enabled() || ($flow['expires'] ?? 0) <= time()) return false;
        $flowHash = self::flowHash($flow);
        db::beginTransaction();
        try{
            $row = $this->repository->lock($flowHash);
            $email = $row ? $row['email'] : ($flow['email'] ?? '');
            $allowed = $this->repository->rate([self::bucket('verify:ip:' . self::ipKey()) => [MailService::limit('verify_ip_hour'), 3600]]) && $this->repository->rate($this->verifyLimits($email));
            if(!$allowed
                || !$row
                || $flow['expires'] <= time()
                || $row['used_at'] !== null
                || !(bool)$row['valid']
                || $row['purpose'] !== $flow['purpose']
                || !isset($flow['email'])
                || strcasecmp($row['email'], $flow['email']) !== 0
                || (int)$row['attempts'] >= MailService::limit('code_attempts')){
                db::commit();
                Logger::write('security', 'email_code_denied', ['action' => $flow['purpose'], 'result' => 'expired_or_limited']);
                return false;
            }
            $this->repository->attempt($flowHash);
            $matches = preg_match('/^[0-9]{6}$/D', $code) && hash_equals($row['code_hash'], self::codeHash($flowHash, $row['purpose'], $row['email'], $code));
            if(!$matches || ($row['purpose'] !== 'register' && !$row['user_id'])){
                if((int)$row['attempts'] + 1 >= MailService::limit('code_attempts'))
                    $this->repository->consume($flowHash);
                db::commit();
                Logger::write('security', 'email_code_denied', ['action' => $flow['purpose'], 'result' => 'invalid']);
                return false;
            }

            if($row['purpose'] === 'register'){
                if($row['email'] !== $flow['email'] || $row['registration_login'] !== $flow['login']){
                    throw new \DomainException('Регистрация устарела. Заполните форму заново.');
                }
                $user = RegistrationService::create($flow, true);
            }else{
                $user = $this->repository->lockUser((int)$row['user_id']);
                if(!$user
                    || (int)$user['auth_version'] !== (int)$row['auth_version']
                    || $user['email'] !== $row['email']
                    || ($row['purpose'] === 'legacy' && (!empty($user['email_verified_at']) || (int)$user['id'] !== (int)$flow['user_id'] || (int)$user['auth_version'] !== (int)$flow['auth_version'] || $user['email'] !== $flow['email']))){
                    db::commit();
                    return false;
                }
                if($row['purpose'] === 'legacy'){
                    (new UserRepository())->confirmEmail((int)$user['id']);
                    $user['auth_version']++;
                }
            }
            $this->repository->consume($flowHash);
            db::commit();
            Logger::write('auth', 'email_code_verified', ['user_id' => $user['id'], 'action' => $row['purpose']]);
            return $user;
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
    }

    public static function validGrant(array $grant): bool{

        return MailService::enabled() && ($grant['expires'] ?? 0) > time()
            && is_string($grant['key_ref'] ?? null)
            && hash_equals(hash_hmac('sha256', 'reset-grant-v422', MailService::key('code')), $grant['key_ref']);
    }

    public function reset(array $grant, string $passwordHash): bool{

        if(!self::validGrant($grant)) return false;
        db::beginTransaction();
        try{
            $user = $this->repository->lockUser((int)$grant['user_id']);
            if(!self::validGrant($grant) || !$user || (int)$user['auth_version'] !== (int)$grant['auth_version'] || $user['email'] !== $grant['email']){
                db::commit();
                return false;
            }
            if(!(new UserRepository())->updateUserPassword((int)$user['id'], $passwordHash, (int)$grant['auth_version'], true)){
                db::rollBack();
                return false;
            }
            db::commit();
            Logger::write('auth', 'password_reset_completed', ['user_id' => $user['id']]);
            return true;
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
    }
}
