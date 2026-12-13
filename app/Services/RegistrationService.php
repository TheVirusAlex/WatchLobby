<?php

namespace App\Services;

use App\Core\Database as db;
use App\Repository\VerificationRepository;
use App\Repository\UserRepository;
use App\Utils\Legal;
use App\Utils\Logger;

final class RegistrationService{

    public const CONFLICT = 'Не удалось зарегистрироваться с указанными данными. Попробуйте другие данные или войдите в существующий аккаунт.';

    // Этот лимит работает независимо от почтового секрета и SMTP.
    public static function allowAttempt(): bool{

        $bucket = hash('sha256', 'registration:ip:' . VerificationService::ipKey());
        // Без почтового Cron выполняем ограниченную фоновую очистку при запросах.
        if(!MailService::enabled() && random_int(1, 100) === 1){
            (new VerificationRepository())->pruneRateBatch();
        }
        return VerificationRepository::allow([$bucket => [20, 3600]]);
    }

    // Транзакцию открывает вызывающий код. Индексы UNIQUE защищают от конкурентной регистрации.
    public static function create(array $data, bool $verified): array{

        $repository = new VerificationRepository();
        if(!hash_equals(Legal::revision(), $data['legal_revision'])){
            throw new \DomainException('Регистрация устарела. Заполните форму заново.');
        }
        if(!$repository->registrationAvailable($data['email'], $data['login'], true)){
            throw new \DomainException(self::CONFLICT);
        }
        // При отключённом модуле создаётся только неподтверждённый аккаунт.
        if($verified ? !MailService::enabled() : MailService::requiresVerification()){
            throw new \RuntimeException('Registration mode changed.');
        }
        $id = (new UserRepository())->insertRegistration($data, $verified);
        Legal::recordRevision('u:' . $id, $data['legal_revision']);
        $user = $repository->lockUser($id);
        if(!$user) throw new \RuntimeException('New account is unavailable.');
        db::afterCommit(static fn() => Logger::write('auth', 'registered', ['user_id' => $id]));
        return $user;
    }

    public static function createWithoutMail(array $data): array{

        // При взаимной блокировке MySQL уже откатил транзакцию. Внешних эффектов до commit нет.
        for($attempt = 0; ; $attempt++){
            db::beginTransaction();
            try{
                $user = self::create($data, false);
                db::commit();
                return $user;
            }catch(\Throwable $e){
                db::rollBack();
                if($attempt || !$e instanceof \PDOException || (int)($e->errorInfo[1] ?? 0) !== 1213)
                    throw $e;

                usleep(random_int(10000, 40000));
            }
        }
    }
}
