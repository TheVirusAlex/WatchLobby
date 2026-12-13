<?php

if(PHP_SAPI !== 'cli'){
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root){
    if(str_starts_with($class, 'App\\')){
        $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if(is_file($file)) require $file;
    }
});

use App\Services\MailService;
use App\Core\Database as db;
use App\Repository\VerificationRepository;
use App\Utils\Logger;

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
try{
    if(!MailService::enabled()) exit(MailService::requiresVerification() ? 1 : 0);
    $repository = new VerificationRepository();
    $repository->prune();
    MailService::key('code');
    if(!is_file($root . '/vendor/autoload.php')) throw new RuntimeException('Composer dependencies missing.');
    require $root . '/vendor/autoload.php';
    if(!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) throw new RuntimeException('PHPMailer missing.');
    $mail = new MailService();
    $deadline = time() + 45;
    for($i = 0; $i < 100 && time() < $deadline; $i++){
        $job = $repository->nextJob();
        if(!$job) break;
        $row = false;
        try{

            db::executeQuery('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            db::beginTransaction();
            $row = $repository->delivery($job, MailService::limit('code_attempts'));
            if(!$row){
                db::commit();
                continue;
            }
            $code = MailService::open($job['payload'], $job['flow_hash'] . $job['code_hash']);
            $mail->sendCode($row['email'], $row['purpose'], $code);
            db::commit();
            Logger::write('mail', 'email_sent', ['user_id' => $row['user_id'], 'action' => $row['purpose']]);
        }catch(Throwable $e){
            db::rollBack();
         
            Logger::write('mail', 'email_delivery_failed', [
                'user_id' => $row['user_id'] ?? null,
                'action' => $row['purpose'] ?? null,
                'error_type' => get_class($e)
            ]);
        }finally{
            unset($code);
        }
    }
}catch(Throwable $e){
    Logger::exception($e, 'mail');
    exit(1);
}
