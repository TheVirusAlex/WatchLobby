<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Repository\RoomRepository;
use App\Repository\RoomMemberRepository;
use App\Utils\AuthHelper;
use App\Utils\Csrf;
use App\Utils\AvatarProcessor;
use App\Utils\VideoSource;
use App\Utils\Legal;
use App\Utils\Logger;
use App\Core\Database as db;
use App\Repository\ReportRepository;
use App\Repository\VerificationRepository;
use App\Services\VerificationService;

class RoomController extends Controller{

    private RoomRepository $roomRepository;
    private RoomMemberRepository $memberRepository;

    public function __construct(){

        $this->roomRepository = new RoomRepository();
        $this->memberRepository = new RoomMemberRepository();
    }

    private function post(string $key): string{
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    }

    private function roomId(mixed $value): int{
        return (int)(filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]) ?: 0);
    }

    private function csrf(): void{

        if(!Csrf::verifyRequest()){
            $this->errorPage(403, 'Сессия формы устарела. Обновите страницу.');
        }
    }

    private function error(string $message, int $status = 403): void{
        $this->errorPage($status, $message);
    }

    private function identity(): array{

        $wasLoggedIn = isset($_SESSION['user']);
        $user = AuthHelper::user();

        if($user)
            return ['user_id' => (int)$user['id'], 'guest_token_hash' => null, 'guest_name' => null];

        if($wasLoggedIn)
            throw new \DomainException('Аккаунт недоступен.');

        $token = $_COOKIE['wl_guest'] ?? null;

        if(!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)){
            $token = bin2hex(random_bytes(32));
            setcookie('wl_guest', $token, [
                'expires' => time() + 86400 * 30,
                'path' => '/',
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
            $_COOKIE['wl_guest'] = $token;
        }

        $hash = hash('sha256', $token);
        return ['user_id' => null, 'guest_token_hash' => $hash, 'guest_name' => 'Гость-' . substr($hash, 0, 8)];

    }

    public function legalForm(): void{

        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $this->view('legal-confirm', ['room_id' => $this->roomId($_GET['room_id'] ?? null), 'invite' => is_string($_GET['invite'] ?? null) ? $_GET['invite'] : '']);
    }

    public function acceptLegal(): void{

        $this->csrf();
        $id = $this->roomId($_POST['room_id'] ?? null);
        $invite = $this->post('invite');
        try{
            db::beginTransaction();
            Legal::record(Legal::actor($this->identity()));
            db::commit();
        }catch(\DomainException $e){
            db::rollBack();
            $this->view('legal-confirm', ['error' => $e->getMessage(), 'room_id' => $id, 'invite' => $invite]);
            return;
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
        $this->redirect($id ? '/room?id=' . $id . '&invite=' . rawurlencode($invite) : '/');
    }

    public function createRoom(): void{

        if(!AuthHelper::check())
            $this->redirect('/login');

        $id = (int)AuthHelper::user()['id'];
        $tariff = $this->roomRepository->getTariff($id);
        $this->view('create-room', [
            'premium' => (bool)$tariff['premium'],
            'room_count' => $this->roomRepository->countRooms($id),
            'error' => $_SESSION['room_error'] ?? null
        ]);
        unset($_SESSION['room_error']);

    }

    public function saveRoom(): void{

        $this->csrf();
        if(!AuthHelper::check())
            $this->redirect('/login');

        $cover = null;
        $directory = __DIR__ . '/../../public/uploads/room-covers';

        try{
            $name = trim($this->post('roomName'));
            $url = trim($this->post('roomVideoUrl'));
            $private = $this->post('accessPublic') !== 'True';
            $max = (int)filter_var($this->post('maxParticipants'), FILTER_VALIDATE_INT);
            $password = $this->post('password');

            if($name === '' || !preg_match('/^.{1,100}$/usD', $name))
                throw new \DomainException('Название: от 1 до 100 символов.');

            $source = VideoSource::parse($url);

            if($max < 2 || $max > 10)
                throw new \DomainException('Недопустимый лимит участников.');

            if($this->post('passwordEnabled') === '1' && (!$private || strlen($password) < 4 || strlen($password) > 72 || str_contains($password, "\0")))
                throw new \DomainException('Пароль приватной комнаты: от 4 до 72 байт.');

            $passwordHash = $private && $this->post('passwordEnabled') === '1' ? password_hash($password, PASSWORD_DEFAULT) : null;

            if(isset($_FILES['cover']) && $_FILES['cover']['error'] !== UPLOAD_ERR_NO_FILE){
                $file = $_FILES['cover'];
                if($file['error'] !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']))
                    throw new \DomainException('Не удалось загрузить обложку.');

                // Переиспользуем обработку изображения, но чистка временных файлов не должна удалять готовые обложки.
                $temp = $directory . '/temp';
                $cover = AvatarProcessor::processAvatar($file['tmp_name'], $temp, 400);
                if(!$cover || !rename($temp . '/' . $cover, $directory . '/' . $cover))
                    throw new \DomainException('Некорректная обложка.');
            }

            $id = $this->createRoomRecord((int)AuthHelper::user()['id'], [
                'name' => $name,
                'video_url' => $source['url'],
                'video_provider' => $source['provider'],
                'cover' => $cover,
                'is_private' => (int)$private,
                'requires_approval' => (int)($this->post('withoutApproval') !== '1'),
                'allow_guests' => (int)($this->post('allowGuests') === '1'),
                'max_participants' => $max,
                'password_hash' => $passwordHash
            ]);

        }catch(\DomainException $e){
            if($cover && is_file($directory . '/' . $cover))
                unlink($directory . '/' . $cover);
            $_SESSION['room_error'] = $e->getMessage();
            $this->redirect('/createroom');
        }catch(\Throwable $e){
            if($cover && is_file($directory . '/' . $cover))
                unlink($directory . '/' . $cover);
            throw $e;
        }

        Logger::write('rooms', 'created', ['room_id' => $id]);
        $this->redirect('/room?id=' . $id);

    }

    public function room(): void{

        header('Cache-Control: no-store');
        header('Referrer-Policy: strict-origin');
        $id = $this->roomId($_GET['id'] ?? null);
        $room = $this->roomRepository->getRoom($id);

        if(!$room || $room['is_deleted']){
            $this->error('Комната не найдена.', 404);
            return;
        }

        if(!VideoSource::enabled($room['video_provider'] ?? 'direct') || !$this->roomRepository->isAvailable($room)){
            $this->error('Комната заблокирована или подписка владельца истекла.');
            return;
        }

        try{
            $identity = $this->identity();
        }catch(\DomainException $e){
            $this->error($e->getMessage());
            return;
        }

        if(!$room['allow_guests'] && $identity['user_id'] === null){
            $this->error('Для входа необходимо авторизоваться.', 401);
            return;
        }

        if(!Legal::accepted(Legal::actor($identity))){
            $this->redirect('/legal/accept?room_id=' . $id . '&invite=' . rawurlencode(is_string($_GET['invite'] ?? null) ? $_GET['invite'] : ''));
        }
        $owner = $identity['user_id'] === (int)$room['owner_id'];
        $inspection = ($_GET['inspect'] ?? '') === '1' && AuthHelper::isAdmin();
        if($inspection){
            $this->view('room', [
                'title' => $room['name'],
                'room' => $room,
                'owner' => false,
                'inspection' => true,
                'drive_key' => VideoSource::config()['drive_browser_key'] ?? ''
            ]);
            return;
        }
        $member = $this->memberRepository->find($id, $identity);
        if($member && $member['inspection_only']) $member = false;

        if($member && $member['banned']){
            $this->error('Вы заблокированы в этой комнате.');
            return;
        }

        if($member && $member['status'] === 'banned'){
            $this->view('room-access', [
                'title' => 'Вход в комнату', 'room_id' => $id, 'invite' => '',
                'password_required' => false, 'join' => true
            ]);
            return;
        }

        if(!$member && !$owner){
            $invite = $_GET['invite'] ?? '';
            if($room['is_private'] && (!is_string($invite) || !hash_equals($room['invite_token'], $invite))){
                $this->error('Требуется ссылка-приглашение.');
                return;
            }

            $this->view('room-access', [
                'title' => 'Вход в комнату',
                'room_id' => $id,
                'invite' => $room['is_private'] ? $invite : '',
                'password_required' => !empty($room['password_hash']),
                'join' => true,
                'error' => $_SESSION['join_error'] ?? null
            ]);
            unset($_SESSION['join_error']);
            return;
        }

        if($member && $member['status'] !== 'approved'){
            $this->view('room-access', ['title' => 'Ожидание одобрения', 'pending' => true, 'room_id' => $id]);
            return;
        }

        Logger::write('rooms', 'room_opened', ['room_id' => $id, 'member_id' => $member['id'] ?? null]);
        $this->view('room', [
            'title' => $room['name'],
            'room' => $room,
            'member' => $member,
            'owner' => $owner,
            'drive_key' => VideoSource::config()['drive_browser_key'] ?? ''
        ]);

    }

    public function joinRoom(): void{

        $this->csrf();
        $id = $this->roomId($_POST['room_id'] ?? null);
        $room = $this->roomRepository->getRoom($id);
        if(!$room || !VideoSource::enabled($room['video_provider'] ?? 'direct') || !$this->roomRepository->isAvailable($room)){
            $this->error('Комната недоступна.');
            return;
        }

        try{
            $identity = $this->identity();
        }catch(\DomainException $e){
            $this->error($e->getMessage());
            return;
        }

        if(!$room['allow_guests'] && $identity['user_id'] === null){
            $this->error('Требуется авторизация.', 401);
            return;
        }

        if(!Legal::accepted(Legal::actor($identity)))
            $this->error('Сначала подтвердите согласие с условиями.');

        $owner = $identity['user_id'] === (int)$room['owner_id'];
        $member = $this->memberRepository->find($id, $identity);
        if($member && !$member['inspection_only']){
            if($member['status'] === 'banned' && !$member['banned'])
                $this->memberRepository->resetExpiredBan((int)$member['id'], (bool)$room['requires_approval']);
            $this->redirect('/room?id=' . $id);
        }

        $invite = $this->post('invite');
        if(!$owner && $room['is_private'] && !hash_equals($room['invite_token'], $invite)){
            $this->error('Недействительное приглашение.');
            return;
        }

        if(!$owner && $room['password_hash']){
            $last = (int)($_SESSION['room_password_attempt'][$id] ?? 0);
            $bucket = hash('sha256', 'room:' . $id . ':' . VerificationService::ipKey());
            if(time() - $last < 2 || !VerificationRepository::allow([$bucket => [15, 900]])){
                $this->error('Повторите попытку через несколько секунд.', 429);
                return;
            }
            $_SESSION['room_password_attempt'][$id] = time();
            $password = $this->post('password');
            if(strlen($password) > 72 || str_contains($password, "\0") || !password_verify($password, $room['password_hash'])){
                Logger::write('security', 'room_password_failed', ['room_id' => $id]);
                $_SESSION['join_error'] = 'Неверный пароль.';
                $this->redirect('/room?id=' . $id . '&invite=' . rawurlencode($invite));
            }
        }

        $member = $this->memberRepository->join($id, $identity, $owner || !$room['requires_approval'] ? 'approved' : 'pending');
        Logger::write('rooms', 'join_requested', ['room_id' => $id, 'member_id' => $member['id'], 'status' => $member['status']]);
        $this->redirect('/room?id=' . $id);

    }

    public function status(): void{

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $id = $this->roomId($_GET['id'] ?? null);
        $room = $this->roomRepository->getRoom($id);
        $identity = $this->identity();
        $member = $room ? $this->memberRepository->find($id, $identity) : false;
        $status = $room && VideoSource::enabled($room['video_provider'] ?? 'direct') && $this->roomRepository->isAvailable($room) && ($room['allow_guests'] || $identity['user_id'] !== null) && $member && !$member['inspection_only'] && Legal::accepted(Legal::actor($identity)) ? $member['status'] : 'unavailable';
        echo json_encode(['status' => $status]);
    }

    public function ticket(): void{

        $this->csrf();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $room = $this->roomRepository->getRoom($this->roomId($_POST['room_id'] ?? null));
        try{
            $identity = $this->identity();
        }catch(\DomainException $e){
            $identity = null;
        }

        $inspection = $this->post('inspect') === '1' && AuthHelper::isAdmin();
        $member = false;
        if($room && $identity && $this->roomRepository->isAvailable($room)
            && VideoSource::enabled($room['video_provider'])
            && ($room['allow_guests'] || $identity['user_id'] !== null)
            && Legal::accepted(Legal::actor($identity))){

            $bucket = hash('sha256', 'ticket:' . session_id());
            if(!VerificationRepository::allow([$bucket => [60, 60]]))
                $this->errorPage(429);

            $id = (int)$room['id'];
            $member = $this->memberRepository->find($id, $identity);
            if($inspection){
                $member = $this->memberRepository->inspectionMember($id, $identity);
                ReportRepository::audit($identity['user_id'], 'room:inspect', 'room', $id);
            }elseif($identity['user_id'] === (int)$room['owner_id'] && (!$member || $member['inspection_only'])){
                $member = $this->memberRepository->join($id, $identity, 'approved');
            }
        }

        if(!$member || (!$inspection && ($member['status'] !== 'approved' || $member['inspection_only']))){
            http_response_code(403);
            echo json_encode(['error' => 'Доступ запрещён.']);
            return;
        }

        echo json_encode(['ticket' => $this->memberRepository->issueTicket((int)$member['id'], hash('sha256', session_id()), $inspection)]);

    }

    public function deleteRoom(): void{

        $this->csrf();
        if(!AuthHelper::check())
            $this->redirect('/login');

        $roomId = $this->roomId($_POST['room_id'] ?? null);
        $actor = (int)AuthHelper::user()['id'];
        $room = $this->roomRepository->getRoom($roomId);
        db::beginTransaction();
        try{
            if(!$room || !$this->roomRepository->deleteRoom($roomId, $actor))
                throw new \DomainException('Нет прав на удаление или комната не найдена.');
            if(AuthHelper::isAdmin() && ($actor !== (int)$room['owner_id'] || $this->post('return') === 'admin')){
                ReportRepository::audit($actor, 'room:delete', 'room', $roomId);
            }
            db::commit();
            Logger::write('rooms', 'deleted', ['room_id' => $roomId]);
        }catch(\DomainException $e){
            db::rollBack();
            $this->backWithError($this->post('return') === 'admin' && AuthHelper::isAdmin() ? '/admin/rooms' : '/profile', $e->getMessage());
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
        $this->redirect($this->post('return') === 'admin' && AuthHelper::isAdmin() ? '/admin/rooms' : '/profile');
    }

    private function reportTarget(array $query, array $identity): array{

        $type = $query['target_type'] ?? 'room';
        $roomId = $this->roomId($query['room_id'] ?? null);
        $room = $roomId ? $this->roomRepository->getRoom($roomId) : false;
        $member = $room ? $this->memberRepository->find($roomId, $identity) : false;
        if($roomId && (!$room || !$this->roomRepository->isAvailable($room)
            || !VideoSource::enabled($room['video_provider'])
            || ($member && $member['banned'])
            || ($room['is_private'] && $identity['user_id'] !== (int)$room['owner_id']
                && (!$member || $member['status'] !== 'approved' || $member['inspection_only'])))){
            throw new \DomainException('Комната недоступна.');
        }
        if($type === 'room' && $room){
            return ['target_type' => 'room', 'target_id' => $roomId, 'room_id' => $roomId, 'target_name' => $room['name']];
        }
        if($type === 'member' && $room && $member && $member['status'] === 'approved'){
            $target = $this->memberRepository->get((int)filter_var($query['member_id'] ?? null, FILTER_VALIDATE_INT));
            if($target && $target['status'] === 'approved' && !$target['inspection_only'] && !$target['user_deleted'] && !$target['user_banned'] && (int)$target['room_id'] === $roomId && $target['id'] != $member['id']){
                return [
                    'target_type' => $target['user_id'] === null ? 'guest' : 'user',
                    'target_id' => (int)($target['user_id'] ?? $target['id']),
                    'room_id' => $roomId,
                    'target_name' => $target['login']
                ];
            }
        }
        if($type === 'user' && !$roomId){
            $id = $this->roomId($query['user_id'] ?? null);
            $target = (new \App\Repository\UserRepository())->getPublicProfileById($id);
            if($target && $id !== $identity['user_id']){
                return ['target_type' => 'user', 'target_id' => $id, 'room_id' => $roomId, 'target_name' => $target['login']];
            }
        }
        throw new \DomainException('Объект жалобы недоступен.');
    }

    public function sendReport(): void{

        $this->csrf();
        $target = null;
        try{
            $identity = $this->identity();
            $target = $this->reportTarget($_POST, $identity);
            if(!Legal::accepted(Legal::actor($identity))){
                db::beginTransaction();
                try{
                    Legal::record(Legal::actor($identity));
                    db::commit();
                }catch(\Throwable $e){
                    db::rollBack();
                    throw $e;
                }
            }
            $this->createReport($identity, $target, $this->post('reason'), trim($this->post('description')));
            $this->view('report', ['success' => true]);
        }catch(\DomainException $e){
            if(!$target) $this->errorPage(403, $e->getMessage());
            $this->view('report', ['error' => $e->getMessage(), 'target' => $target, 'query' => $_POST]);
        }
    }

    public function reportForm(): void{

        try{
            $target = $this->reportTarget($_GET, $this->identity());
            $this->view('report', ['target' => $target, 'query' => $_GET]);
        }catch(\DomainException $e){
            $this->errorPage(403, $e->getMessage());
        }
    }

    private function createReport(array $identity, array $target, string $reason, string $description): void{

        if(!in_array($reason, ReportRepository::REASONS, true) || !preg_match('/^.{1,2000}$/usD', $description)){
            throw new \DomainException('Укажите причину и описание до 2000 символов.');
        }

        $actor = $identity['user_id'] !== null ? 'u:' . $identity['user_id'] : 'g:' . $identity['guest_token_hash'];
        $key = hash('sha256', $actor . ':' . $target['target_type'] . ':' . $target['target_id']);

        $repository = new ReportRepository();
        db::beginTransaction();

        try{

            $last = $repository->lockRate($actor);
            if($last && strtotime($last . ' UTC') > time() - 60){
                throw new \DomainException('Подождите минуту перед отправкой следующей жалобы.');
            }

            if($repository->hasOpenReport($key)){
                throw new \DomainException('На этот объект уже отправлена жалоба.');
            }

            $reportId = $repository->insertReport($identity, $target, $reason, $description, $key);

            db::afterCommit(static fn() => \App\Utils\Logger::write('users', 'report_created', [
                'report_id' => $reportId,
                'user_id' => $identity['user_id'],
                'guest_ref' => \App\Utils\Logger::guestRef($identity['guest_token_hash'] ?? null),
                'target_type' => $target['target_type'],
                'target_id' => $target['target_id'],
                'room_id' => $target['room_id']
            ]));

            $repository->touchRate($actor);
            
            db::commit();

        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }

    }

    private function createRoomRecord(int $ownerId, array $room): int{

        db::beginTransaction();

        try{
            $user = $this->roomRepository->getTariff($ownerId, true);

            if(!$user || $user['is_banned'] || $user['is_deleted'])
                throw new \DomainException('Создание комнаты недоступно.');

            $premium = (bool)$user['premium'];

            if($this->roomRepository->countRooms($ownerId) >= ($premium ? 10 : 1))
                throw new \DomainException('Достигнут лимит комнат.');

            if((!$room['is_private'] && !$premium) || $room['max_participants'] > ($premium ? 10 : 3))
                throw new \DomainException('Настройки не соответствуют тарифу.');

            $room['owner_id'] = $ownerId;
            $room['premium_required'] = (int)$premium;
            $room['invite_token'] = bin2hex(random_bytes(32));

            $id = $this->roomRepository->insertRoom($room);
            if(!$id)
                throw new \RuntimeException('Не удалось создать комнату.');
            db::commit();
            return $id;

        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }

    }
}
