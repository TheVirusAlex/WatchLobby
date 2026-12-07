<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Repository\RoomRepository;
use App\Repository\RoomMemberRepository;
use App\Utils\AuthHelper;
use App\Utils\Csrf;
use App\Utils\AvatarProcessor;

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
            http_response_code(403);
            exit('Недействительный запрос. Обновите страницу.');
        }
    }

    private function error(string $message, int $status = 403): void{
        http_response_code($status);
        $this->view('room-access', ['title' => 'Доступ к комнате', 'error' => $message]);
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
            setcookie('wl_guest', $token, ['expires' => time() + 86400 * 30, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
            $_COOKIE['wl_guest'] = $token;
        }

        $hash = hash('sha256', $token);
        return ['user_id' => null, 'guest_token_hash' => $hash, 'guest_name' => 'Гость-' . substr($hash, 0, 8)];

    }

    public function legalForm(): void
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $this->view('legal-confirm', ['room_id' => $this->roomId($_GET['room_id'] ?? null), 'invite' => is_string($_GET['invite'] ?? null) ? $_GET['invite'] : '']);
    }

    public function acceptLegal(): void
    {
        $this->csrf();
        $id = $this->roomId($_POST['room_id'] ?? null);
        $invite = $this->post('invite');
        try {
            \App\Core\Database::beginTransaction();
            \App\Utils\Legal::record(\App\Utils\Legal::actor($this->identity()));
            \App\Core\Database::commit();
        } catch (\DomainException $e) {
            \App\Core\Database::rollBack();
            $this->view('legal-confirm', ['error' => $e->getMessage(), 'room_id' => $id, 'invite' => $invite]);
            return;
        } catch (\Throwable $e) {
            \App\Core\Database::rollBack();
            throw $e;
        }
        $this->redirect($id ? '/room?id=' . $id . '&invite=' . rawurlencode($invite) : '/');
    }

    public function createRoom(): void{

        if(!AuthHelper::check())
            $this->redirect('/login');

        $id = (int)AuthHelper::user()['id'];
        $tariff = $this->roomRepository->getTariff($id);
        $this->view('create-room', ['premium' => (bool)$tariff['premium'], 'room_count' => $this->roomRepository->countRooms($id), 'error' => $_SESSION['room_error'] ?? null]);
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
            $max = (int)$this->post('maxParticipants');
            $password = $this->post('password');

            if($name === '' || !preg_match('/^.{1,100}$/usD', $name))
                throw new \DomainException('Название: от 1 до 100 символов.');

            $source = \App\Utils\VideoSource::parse($url);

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

            $id = $this->roomRepository->create((int)AuthHelper::user()['id'], [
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

        if(!\App\Utils\VideoSource::enabled($room['video_provider'] ?? 'direct') || !$this->roomRepository->isAvailable($room)){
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
            $this->error('Для входа необходимо авторизоваться.');
            return;
        }

        if (!\App\Utils\Legal::accepted(\App\Utils\Legal::actor($identity))) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $this->error('Сначала подтвердите юридические документы.');
                return;
            }
            $this->redirect('/legal/accept?room_id=' . $id . '&invite=' . rawurlencode(is_string($_GET['invite'] ?? null) ? $_GET['invite'] : ''));
        }
        $owner = $identity['user_id'] === (int)$room['owner_id'];
        $member = $this->memberRepository->find($id, $identity);

        if($owner && !$member)
            $member = $this->memberRepository->join($id, $identity, 'approved');

        if($member && $member['banned']){
            $this->error('Вы заблокированы в этой комнате.');
            return;
        }

        if($member && $member['status'] === 'banned'){
            $this->memberRepository->resetExpiredBan((int)$member['id'], (bool)$room['requires_approval']);
            $member = $this->memberRepository->find($id, $identity);
        }

        if(!$member){
            $invite = $_GET['invite'] ?? '';
            if($room['is_private'] && (!is_string($invite) || !hash_equals($room['invite_token'], $invite))){
                $this->error('Требуется ссылка-приглашение.');
                return;
            }

            $this->view('room-access', ['title' => 'Вход в комнату', 'room_id' => $id, 'invite' => $room['is_private'] ? $invite : '', 'password_required' => !empty($room['password_hash']), 'join' => true, 'error' => $_SESSION['join_error'] ?? null]);
            unset($_SESSION['join_error']);
            return;
        }

        if($member['status'] !== 'approved'){
            $this->view('room-access', ['title' => 'Ожидание одобрения', 'pending' => true, 'room_id' => $id]);
            return;
        }

        $this->view('room', ['title' => $room['name'], 'room' => $room, 'member' => $member, 'owner' => $owner, 'drive_key' => \App\Utils\VideoSource::config()['drive_browser_key'] ?? '']);

    }

    public function joinRoom(): void{

        $this->csrf();
        $id = $this->roomId($_POST['room_id'] ?? null);
        $room = $this->roomRepository->getRoom($id);
        if(!$room || !\App\Utils\VideoSource::enabled($room['video_provider'] ?? 'direct') || !$this->roomRepository->isAvailable($room)){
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
            $this->error('Требуется авторизация.');
            return;
        }

        if (!\App\Utils\Legal::accepted(\App\Utils\Legal::actor($identity))) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $this->error('Сначала подтвердите юридические документы.');
                return;
            }
            $this->redirect('/legal/accept?room_id=' . $id . '&invite=' . rawurlencode(is_string($_GET['invite'] ?? null) ? $_GET['invite'] : ''));
        }
        $owner = $identity['user_id'] === (int)$room['owner_id'];
        $member = $this->memberRepository->find($id, $identity);
        if($member)
            $this->redirect('/room?id=' . $id);

        $invite = $this->post('invite');
        if(!$owner && $room['is_private'] && !hash_equals($room['invite_token'], $invite)){
            $this->error('Недействительное приглашение.');
            return;
        }

        if(!$owner && $room['password_hash']){
            $last = (int)($_SESSION['room_password_attempt'][$id] ?? 0);
            if(time() - $last < 2){
                $this->error('Повторите попытку через несколько секунд.', 429);
                return;
            }
            $_SESSION['room_password_attempt'][$id] = time();
            if(!password_verify($this->post('password'), $room['password_hash'])){
                $_SESSION['join_error'] = 'Неверный пароль.';
                $this->redirect('/room?id=' . $id . '&invite=' . rawurlencode($invite));
            }
        }

        $this->memberRepository->join($id, $identity, $owner || !$room['requires_approval'] ? 'approved' : 'pending');
        $this->redirect('/room?id=' . $id);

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

        $member = $room && $identity && \App\Utils\Legal::accepted(\App\Utils\Legal::actor($identity)) ? $this->memberRepository->find((int)$room['id'], $identity) : false;
        if(!$room || !\App\Utils\VideoSource::enabled($room['video_provider'] ?? 'direct') || !$this->roomRepository->isAvailable($room) || !$member || $member['status'] !== 'approved' || (!$room['allow_guests'] && $member['user_id'] === null)){
            http_response_code(403);
            echo json_encode(['error' => 'Доступ запрещён.']);
            return;
        }

        echo json_encode(['ticket' => $this->memberRepository->issueTicket((int)$member['id'], hash('sha256', session_id()))]);

    }

    public function deleteRoom(): void{
        $this->csrf();
        if(!AuthHelper::check())
            $this->redirect('/login');

        if(!$this->roomRepository->deleteRoom($this->roomId($_POST['room_id'] ?? null), (int)AuthHelper::user()['id'])){
            $this->error('Нет прав на удаление или комната не найдена.');
            return;
        }

        if (AuthHelper::isAdmin() && $this->post('return') === 'admin') {
            \App\Repository\ReportRepository::audit((int)AuthHelper::user()['id'], 'room:delete', 'room', $this->roomId($_POST['room_id'] ?? null));
        }
        $this->redirect($this->post('return') === 'admin' && AuthHelper::isAdmin() ? '/admin/rooms' : '/profile');
    }

    private function reportTarget(array $query, array $identity): array
    {
        $type = $query['target_type'] ?? 'room';
        $roomId = $this->roomId($query['room_id'] ?? null);
        $room = $roomId ? $this->roomRepository->getRoom($roomId) : false;
        $member = $room ? $this->memberRepository->find($roomId, $identity) : false;
        if ($roomId && (!$room || $room['is_deleted'] || ($room['is_private'] && (!$member || $member['status'] !== 'approved')))) {
            throw new \DomainException('Комната недоступна.');
        }
        if ($type === 'room' && $room) {
            return ['target_type' => 'room', 'target_id' => $roomId, 'room_id' => $roomId, 'target_name' => $room['name']];
        }
        if ($type === 'member' && $room && $member && $member['status'] === 'approved') {
            $target = $this->memberRepository->get((int)($query['member_id'] ?? 0));
            if ($target && (int)$target['room_id'] === $roomId && $target['id'] != $member['id']) {
                return ['target_type' => $target['user_id'] === null ? 'guest' : 'user', 'target_id' => (int)($target['user_id'] ?? $target['id']), 'room_id' => $roomId, 'target_name' => $target['login']];
            }
        }
        if ($type === 'user') {
            $id = $this->roomId($query['user_id'] ?? null);
            $target = (new \App\Repository\UserRepository())->getPublicProfileById($id);
            if ($target && $id !== $identity['user_id']) {
                return ['target_type' => 'user', 'target_id' => $id, 'room_id' => $roomId, 'target_name' => $target['login']];
            }
        }
        throw new \DomainException('Объект жалобы недоступен.');
    }

    public function sendReport(): void
    {
        $this->csrf();
        try {
            $identity = $this->identity();
            if (!\App\Utils\Legal::accepted(\App\Utils\Legal::actor($identity))) {
                \App\Utils\Legal::record(\App\Utils\Legal::actor($identity));
            }
            $target = $this->reportTarget($_POST, $identity);
            (new \App\Repository\ReportRepository())->create($identity, $target, $this->post('reason'), trim($this->post('description')));
            $this->view('report', ['success' => true]);
        } catch (\DomainException $e) {
            $this->view('report', ['error' => $e->getMessage()]);
        }
    }

    public function reportForm(): void
    {
        try {
            $target = $this->reportTarget($_GET, $this->identity());
            $this->view('report', ['target' => $target, 'query' => $_GET]);
        } catch (\DomainException $e) {
            $this->view('report', ['error' => $e->getMessage()]);
        }
    }
}
