<?php

namespace App\Services;

use App\Core\Database as db;
use App\Utils\Legal;
use App\Utils\Logger;
use App\Utils\VideoSource;
use App\Repository\RoomRepository;
use App\Repository\RoomMemberRepository;
use App\Repository\MessageRepository;
use Workerman\Connection\TcpConnection;

class RoomSocket{

    private RoomRepository $roomRepository;
    private RoomMemberRepository $memberRepository;
    private MessageRepository $messageRepository;

    private array $connections = [];
    private array $rooms = [];
    private array $rate = [];

    public function __construct(){

        $this->roomRepository = new RoomRepository();
        $this->memberRepository = new RoomMemberRepository();
        $this->messageRepository = new MessageRepository();
    }

    public function start(): void{

        $this->roomRepository->recoverVideoStates();
        Logger::write('system', 'workerman_started');
    }

    public function connect(TcpConnection $connection): void{

        if(count($this->connections) >= 512){
            $connection->close();
            return;
        }
        $connection->maxPackageSize = 8192;
        $connection->onBufferFull = static fn($client) => $client->destroy();
        $this->connections[$connection->id] = [
            'created' => microtime(true),
            'connection' => $connection,
            'member' => null,
            'session_hash' => null,
            'last' => microtime(true),
            'events' => []
        ];
    }

    private function send(TcpConnection $connection, array $data): void{

        $json = json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $connection->send($json);
    }

    private function broadcast(int $roomId, array $data): void{

        foreach($this->rooms[$roomId]['connections'] ?? [] as $id){
            if(isset($this->connections[$id]))
                $this->send($this->connections[$id]['connection'], $data);
        }
    }

    private function reject(TcpConnection $connection, string $error): void{

        $entry = $this->connections[$connection->id] ?? [];
        Logger::write('security', 'socket_rejected', [
            'connection_id' => $connection->id,
            'user_id' => $entry['member']['user_id'] ?? null,
            'member_id' => $entry['member']['id'] ?? null,
            'room_id' => $entry['member']['room_id'] ?? null,
            'ip' => $entry['client_ip'] ?? null
        ]);
        $connection->close(json_encode(['type' => 'fatal', 'error' => $error], JSON_UNESCAPED_UNICODE));
    }

    private function canJoin(array $room, array $member, bool $inspection = false): bool{

        if(!$this->roomRepository->isAvailable($room) || !VideoSource::enabled($room['video_provider'])
            || $member['user_banned'] || $member['user_deleted']
            || (!$room['allow_guests'] && $member['user_id'] === null)) return false;

        if($inspection) return in_array($member['global_role'] ?? '', ['admin', 'sysadmin'], true);
        return $member['status'] === 'approved' && empty($member['inspection_only']);
    }

    private function isOwner(array $room, array $member): bool{
        return $member['user_id'] !== null && (int)$member['user_id'] === (int)$room['owner_id'];
    }

    private function canModerate(array $room, array $member): bool{
        return empty($member['inspection']) && ($this->isOwner($room, $member) || $member['role'] === 'moderator');
    }

    private function members(int $roomId): array{

        $members = [];
        foreach($this->rooms[$roomId]['connections'] ?? [] as $id){
            $member = $this->connections[$id]['member'] ?? null;
            if($member && empty($member['inspection']))
                $members[(int)$member['id']] = [
                    'id' => (int)$member['id'],
                    'login' => $member['login'],
                    'avatar' => $member['avatar'] ?? null,
                    'role' => $this->isOwner($this->rooms[$roomId]['room'], $member) ? 'owner' : $member['role'],
                    'muted' => (bool)$member['muted']
                ];
        }
        return $members;
    }

    private function position(int $roomId): float{

        $state = $this->rooms[$roomId];
        $position = $state['position'] + ($state['playing'] ? max(0, microtime(true) - $state['time']) : 0);
        return min($state['duration'] ?? 10000000, max(0, $position));
    }

    private function state(int $roomId): array{
        return [
            'type' => 'state',
            'position' => $this->position($roomId),
            'playing' => $this->rooms[$roomId]['playing'],
            'video_url' => $this->rooms[$roomId]['room']['video_url'],
            'video_provider' => $this->rooms[$roomId]['room']['video_provider'] ?? 'direct',
            'revision' => (int)($this->rooms[$roomId]['room']['video_revision'] ?? 0),
            'waiting' => !empty($this->rooms[$roomId]['resume'])
        ];
    }

    private function publishMembers(int $roomId): void{

        $inspectors = [];
        foreach($this->rooms[$roomId]['connections'] ?? [] as $cid){
            $entry = $this->connections[$cid] ?? [];
            if(!empty($entry['inspection'])) $inspectors[$entry['member']['user_id']] = true;
        }
        $this->broadcast($roomId, [
            'type' => 'members',
            'members' => array_values($this->members($roomId)),
            'inspectors' => count($inspectors)
        ]);
    }

    private function publishModeration(int $roomId): void{

        $recipients = [];
        foreach($this->rooms[$roomId]['connections'] ?? [] as $id){
            $entry = $this->connections[$id];
            if($this->canModerate($this->rooms[$roomId]['room'], $entry['member']))
                $recipients[] = $entry['connection'];
        }

        if(!$recipients) return;

        $data = [
            'type' => 'moderation',
            'pending' => $this->memberRepository->pending($roomId),
            'banned' => $this->memberRepository->listBanned($roomId)
        ];

        foreach($recipients as $connection)
            $this->send($connection, $data);
    }

    private function join(TcpConnection $connection, array $data): void{

        MailService::refresh();
        Legal::refresh();
        $member = $this->memberRepository->consumeTicket(is_string($data['ticket'] ?? null) ? $data['ticket'] : '');
        $room = $member ? $this->roomRepository->getRoom((int)$member['room_id']) : false;

        if(!$room || !$this->canJoin($room, $member, !empty($member['inspection'])) || !Legal::accepted(Legal::actor($member))){
            $this->reject($connection, 'Доступ к комнате запрещён.');
            return;
        }

        $tabs = 0;
        foreach($this->connections as $entry){
            if($entry['session_hash'] === $member['session_hash']) $tabs++;
        }
        if($tabs >= 12){
            $this->reject($connection, 'Слишком много подключений.');
            return;
        }

        $roomId = (int)$room['id'];
        $members = $this->members($roomId);
        $limit = min((int)$room['max_participants'], $room['owner_premium'] ? 10 : 3);
        // Одно место остаётся владельцу, даже если он ещё не подключён.
        $ownerPresent = in_array('owner', array_column($members, 'role'), true);
        $available = !$ownerPresent && !$this->isOwner($room, $member) ? $limit - 1 : $limit;
        if(empty($member['inspection']) && !isset($members[(int)$member['id']]) && count($members) >= $available){
            $this->reject($connection, 'Комната заполнена.');
            return;
        }

        if(!isset($this->rooms[$roomId])){
            $this->rooms[$roomId] = [
                'room' => $room,
                'connections' => [],
                'position' => (float)$room['video_position'],
                'playing' => false,
                'time' => microtime(true),
                'saved' => microtime(true),
                'duration' => null,
                'waiting' => [],
                'resume' => false,
                'hold_until' => 0,
                'last_hold' => 0
            ];
        }

        $this->connections[$connection->id]['member'] = $member;
        $this->connections[$connection->id]['session_hash'] = $member['session_hash'];
        $this->connections[$connection->id]['inspection'] = !empty($member['inspection']);
        $this->connections[$connection->id]['client_ip'] = $member['client_ip'] ?? null;
        Logger::write('websocket', 'joined', [
            'user_id' => $member['user_id'],
            'guest_ref' => Logger::guestRef($member['guest_token_hash'] ?? null),
            'member_id' => $member['id'],
            'room_id' => $roomId,
            'ip' => $member['client_ip'] ?? null,
            'connection_id' => $connection->id
        ]);
        $this->rooms[$roomId]['connections'][$connection->id] = $connection->id;
        $this->send($connection, [
            'type' => 'joined',
            'self' => (int)$member['id'],
            'owner' => empty($member['inspection']) && $this->isOwner($room, $member),
            'inspection' => !empty($member['inspection']),
            'moderator' => $this->canModerate($room, $member),
            'history' => $this->messageRepository->history($roomId),
            'video_url' => $room['video_url'],
            'video_provider' => $room['video_provider'] ?? 'direct',
            'revision' => (int)($room['video_revision'] ?? 0)
        ]);
        $this->send($connection, $this->state($roomId));
        $this->publishMembers($roomId);
        $this->publishModeration($roomId);

    }

    private function chat(TcpConnection $connection, array $member, array $data): void{

        if($member['muted'])
            throw new \DomainException('Вы временно не можете писать в чат.');

        $text = is_string($data['text'] ?? null) ? trim($data['text']) : '';
        if(!preg_match('/^.{1,500}$/usD', $text) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $text))
            throw new \DomainException('Сообщение должно содержать от 1 до 500 символов.');

        $id = (int)$member['id'];
        $now = microtime(true);
        $rate = $this->rate[$id] ?? ['times' => [], 'text' => '', 'blocked' => 0];
        $rate['times'] = array_values(array_filter($rate['times'], fn($t) => $now - $t < 30));
        if($rate['blocked'] > $now)
            throw new \DomainException('Антиспам: подождите минуту.');
        if(count($rate['times']) >= 10 || ($rate['times'] && $now - end($rate['times']) < 1)){
            $rate['blocked'] = $now + 60;
            $this->rate[$id] = $rate;
            throw new \DomainException('Антиспам: чат заблокирован на минуту.');
        }
        if($rate['times'] && $rate['text'] === $text && $now - end($rate['times']) < 5)
            throw new \DomainException('Не повторяйте сообщения.');

        $rate['times'][] = $now;
        $rate['text'] = $text;
        $this->rate[$id] = $rate;
        $message = $this->messageRepository->create($member, $text);
        Logger::write('rooms', 'chat_created', [
            'user_id' => $member['user_id'],
            'guest_ref' => Logger::guestRef($member['guest_token_hash'] ?? null),
            'member_id' => $id,
            'room_id' => $member['room_id'],
            'message_id' => $message['id'],
            'ip' => $this->connections[$connection->id]['client_ip'] ?? null
        ]);
        $this->broadcast((int)$member['room_id'], ['type' => 'chat', 'message' => $message]);

    }

    private function updateWait(int $roomId): void{

        if(!isset($this->rooms[$roomId])) return;
        $state = &$this->rooms[$roomId];
        $now = microtime(true);
        foreach($state['waiting'] as $id => $until){
            if($until <= $now || !isset($state['connections'][$id])) unset($state['waiting'][$id]);
        }
        if($state['resume'] && (!$state['waiting'] || $state['hold_until'] <= $now)){
            $state['waiting'] = [];
            $state['resume'] = false;
            $state['playing'] = true;
            $state['time'] = $now;
            $this->roomRepository->saveVideoState($roomId, $state['position'], true);
            $this->broadcast($roomId, $this->state($roomId));
        }
    }

    private function mediaWait(int $roomId, int $connectionId, bool $waiting): void{

        $state = &$this->rooms[$roomId];
        if(!in_array($state['room']['video_provider'], ['youtube', 'vk'], true)) return;
        if(!$waiting){
            unset($state['waiting'][$connectionId]);
            $this->updateWait($roomId);
            return;
        }
        $now = microtime(true);
        $entry = &$this->connections[$connectionId];
        if($now - ($entry['last_wait'] ?? 0) < 65) return;
        $entry['last_wait'] = $now;
        if($state['playing'] && !$state['resume'] && $now - $state['last_hold'] < 120) return;
        $state['waiting'][$connectionId] = $now + 60;
        if($state['playing'] && !$state['resume']){
            $state['position'] = $this->position($roomId);
            $state['time'] = $now;
            $state['playing'] = false;
            $state['resume'] = true;
            $state['hold_until'] = $now + 60;
            $state['last_hold'] = $now;
            $this->roomRepository->saveVideoState($roomId, $state['position'], false);
            $this->broadcast($roomId, $this->state($roomId));
        }
    }

    private function video(int $roomId, array $data): void{

        $position = $data['position'] ?? null;
        $playing = $data['playing'] ?? null;
        if(!is_numeric($position) || !is_finite((float)$position) || $position < 0 || $position > 10000000 || !is_bool($playing))
            throw new \DomainException('Некорректная позиция видео.');

        $duration = $data['duration'] ?? null;
        if(is_numeric($duration) && is_finite((float)$duration) && $duration > 0 && $duration <= 10000000)
            $this->rooms[$roomId]['duration'] = (float)$duration;

        $position = min((float)$position, $this->rooms[$roomId]['duration'] ?? 10000000);
        if($this->rooms[$roomId]['duration'] !== null && $position >= $this->rooms[$roomId]['duration'])
            $playing = false;
        $this->updateWait($roomId);
        $state = &$this->rooms[$roomId];
        if($playing && $state['waiting']){
            if(!$state['resume']){
                $state['hold_until'] = microtime(true) + 60;
                $state['last_hold'] = microtime(true);
            }
            $state['resume'] = true;
            $playing = false;
        }elseif(!$playing) $state['resume'] = false;
        $this->roomRepository->saveVideoState($roomId, $position, $playing);
        $this->rooms[$roomId]['position'] = $position;
        $this->rooms[$roomId]['playing'] = $playing;
        $this->rooms[$roomId]['time'] = microtime(true);
        $this->rooms[$roomId]['saved'] = microtime(true);
        $this->broadcast($roomId, $this->state($roomId));

    }

    private function moderate(array $room, array $member, array $data): void{

        if(!$this->canModerate($room, $member))
            throw new \DomainException('Недостаточно прав.');

        $action = $data['action'] ?? '';
        if(!is_int($data['id'] ?? null) && !is_string($data['id'] ?? null))
            throw new \DomainException('Некорректный идентификатор.');
        $id = (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
        $roomId = (int)$room['id'];

        if(!is_string($action))
            throw new \DomainException('Некорректное действие.');

        if($action === 'delete_message' && $id > 0){
            $this->messageRepository->delete($roomId, $id);
            $this->broadcast($roomId, ['type' => 'delete_message', 'id' => $id]);
            return;
        }

        $target = $this->memberRepository->get($id);
        if(!$target || (int)$target['room_id'] !== $roomId || $this->isOwner($room, $target) || $id === (int)$member['id'])
            throw new \DomainException('Недопустимое действие.');
        if(!$this->isOwner($room, $member) && ($target['role'] === 'moderator' || in_array($action, ['moderator', 'member'], true)))
            throw new \DomainException('Недостаточно прав.');

        if($action !== 'kick' && !$this->memberRepository->moderate($roomId, $id, $action))
            throw new \DomainException('Неизвестное действие.');

        foreach($this->rooms[$roomId]['connections'] ?? [] as $connectionId){
            if((int)$this->connections[$connectionId]['member']['id'] !== $id)
                continue;
            if(in_array($action, ['kick', 'ban', 'tempban'], true))
                $this->reject($this->connections[$connectionId]['connection'], 'Вы отключены модератором.');
            else{
                $fresh = $this->memberRepository->get($id);
                $fresh['inspection'] = !empty($this->connections[$connectionId]['inspection']);
                $this->connections[$connectionId]['member'] = $fresh;
                $this->send($this->connections[$connectionId]['connection'], [
                    'type' => 'permissions',
                    'owner' => false,
                    'moderator' => empty($fresh['inspection']) && $fresh['role'] === 'moderator'
                ]);
            }
        }

        $this->publishMembers($roomId);
        $this->publishModeration($roomId);

    }

    private function changeSource(array $room, array $member, array $data, ?string $ip): void{

        if(!$this->canModerate($room, $member) || ($data['revision'] ?? -1) !== (int)$room['video_revision'])
            throw new \DomainException('Недостаточно прав или источник уже изменился.');

        $source = VideoSource::parse(is_string($data['url'] ?? null) ? $data['url'] : '');
        // Согласие участника распространяется только на выбранную платформу.
        if($source['provider'] !== $room['video_provider'])
            throw new \DomainException('Для смены платформы создайте новую комнату.');

        if($source['url'] === $room['video_url']) return;

        $roomId = (int)$room['id'];
        $this->roomRepository->changeVideo($roomId, $source['provider'], $source['url']);
        $state = &$this->rooms[$roomId];
        $state['room'] = $this->roomRepository->getRoom($roomId);
        $state['position'] = 0;
        $state['playing'] = false;
        $state['duration'] = null;
        $state['waiting'] = [];
        $state['resume'] = false;
        $state['last_hold'] = 0;
        foreach($state['connections'] as $id)
            $this->connections[$id]['last_wait'] = 0;

        $state['time'] = microtime(true);
        $this->broadcast($roomId, $this->state($roomId));
        Logger::write('rooms', 'source_changed', [
            'user_id' => $member['user_id'], 'room_id' => $roomId, 'member_id' => $member['id'],
            'provider' => $source['provider'], 'ip' => $ip
        ]);
    }

    public function message(TcpConnection $connection, mixed $raw): void{

        if(!isset($this->connections[$connection->id]))
            return;

        try{
            $entry = &$this->connections[$connection->id];
            $now = microtime(true);
            $entry['events'] = array_values(array_filter($entry['events'], fn($t) => $now - $t < 5));
            if(count($entry['events']) >= 40){
                $this->reject($connection, 'Слишком много запросов.');
                return;
            }
            $entry['events'][] = $now;
            $entry['last'] = $now;

            $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            if(!is_array($data))
                throw new \DomainException('Некорректный запрос.');
            $type = $data['type'] ?? '';

            if(!$entry['member']){
                if($type !== 'join'){
                    $this->reject($connection, 'Требуется подключение к комнате.');
                    return;
                }
                $this->join($connection, $data);
                return;
            }

            if($type === 'ping'){
                $this->send($connection, ['type' => 'pong']);
                return;
            }

            $sessions = [$connection->id => [$entry['member']['id'], $entry['session_hash']]];
            $active = $this->memberRepository->activeMembers((int)$entry['member']['room_id'], $sessions);
            $member = $active[$connection->id] ?? null;
            $room = $member ? $this->roomRepository->getRoom((int)$member['room_id']) : false;
            if(!$room || !$this->canJoin($room, $member, !empty($entry['inspection']))){
                $this->reject($connection, 'Доступ к комнате прекращён.');
                return;
            }
            $member['inspection'] = !empty($entry['inspection']);
            if($member['inspection']) throw new \DomainException('Режим проверки: только просмотр.');
            $entry['member'] = $member;
            $roomId = (int)$room['id'];
            $this->rooms[$roomId]['room'] = $room;

            switch($type){
                case 'chat':
                    $this->chat($connection, $member, $data);
                    break;
                case 'media_wait':
                case 'media_ready':
                    if(($data['revision'] ?? -1) !== (int)($room['video_revision'] ?? 0)) break;
                    $this->mediaWait($roomId, $connection->id, $type === 'media_wait');
                    break;
                case 'source':
                    $this->changeSource($room, $member, $data, $entry['client_ip'] ?? null);
                    break;
                case 'video':
                    if(($data['revision'] ?? -1) !== (int)($room['video_revision'] ?? 0))
                        throw new \DomainException('Видео уже изменилось.');
                    if(!$this->canModerate($room, $member))
                        throw new \DomainException('Управлять видео может только владелец или модератор.');
                    $this->video($roomId, $data);
                    Logger::write('rooms', 'playback_command', [
                        'user_id' => $member['user_id'],
                        'guest_ref' => Logger::guestRef($member['guest_token_hash'] ?? null),
                        'member_id' => $member['id'],
                        'room_id' => $roomId,
                        'ip' => $entry['client_ip'] ?? null,
                        'status' => $data['playing']?'play':'pause'
                    ]);
                    break;
                case 'moderate':
                    $this->moderate($room, $member, $data);
                    Logger::write('rooms', 'moderated', [
                        'user_id' => $member['user_id'],
                        'guest_ref' => Logger::guestRef($member['guest_token_hash'] ?? null),
                        'member_id' => $member['id'],
                        'room_id' => $roomId,
                        'action' => is_string($data['action'] ?? null)?$data['action']:'',
                        'target_id' => (int)($data['id'] ?? 0),
                        'ip' => $entry['client_ip'] ?? null
                    ]);
                    break;
                default:
                    throw new \DomainException('Неизвестная команда.');
            }

        }catch(\DomainException|\JsonException $e){
            Logger::write('security', 'socket_denied', [
                'user_id' => $entry['member']['user_id'] ?? null,
                'member_id' => $entry['member']['id'] ?? null,
                'room_id' => $entry['member']['room_id'] ?? null,
                'ip' => $entry['client_ip'] ?? null,
                'error_type' => get_class($e)
            ]);
            $this->send($connection, ['type' => 'error', 'error' => $e instanceof \JsonException ? 'Некорректный запрос.' : $e->getMessage()]);
        }catch(\Throwable $e){
            Logger::exception($e);
            db::resetConnection();
            $this->reject($connection, 'Ошибка сервера комнаты.');
        }

    }

    public function disconnect(TcpConnection $connection): void{

        $member = $this->connections[$connection->id]['member'] ?? null;
        if($member)
            Logger::write('websocket', 'disconnected', [
            'user_id' => $member['user_id'],
            'guest_ref' => Logger::guestRef($member['guest_token_hash'] ?? null),
            'member_id' => $member['id'],
            'room_id' => $member['room_id'],
            'ip' => $this->connections[$connection->id]['client_ip'] ?? null
        ]);
        unset($this->connections[$connection->id]);
        if(!$member)
            return;

        $roomId = (int)$member['room_id'];
        if(!isset($this->rooms[$roomId]))
            return;
        unset($this->rooms[$roomId]['connections'][$connection->id], $this->rooms[$roomId]['waiting'][$connection->id]);
        if($this->rooms[$roomId]['connections']){
            try{
                $this->updateWait($roomId);
            }catch(\Throwable $e){
                Logger::exception($e);
                db::resetConnection();
            }
        }

        if($this->rooms[$roomId]['connections']){
            $this->publishMembers($roomId);
            return;
        }

        // Фиксируем момент отключения последнего соединения, даже если БД временно недоступна.
        $this->rooms[$roomId]['position'] = $this->position($roomId);
        $this->rooms[$roomId]['playing'] = false;
        try{
            $this->roomRepository->saveVideoState($roomId, $this->rooms[$roomId]['position'], false);
            unset($this->rooms[$roomId]);
        }catch(\Throwable $e){
            Logger::exception($e);
            db::resetConnection();
        }

    }

    public function tick(): void{

        try{
            $now = microtime(true);
            foreach(array_keys($this->connections) as $id){
                if(!isset($this->connections[$id]))
                    continue;
                $entry = $this->connections[$id];
                if($now - ($entry['member'] ? $entry['last'] : $entry['created']) > ($entry['member'] ? 45 : 10))
                    $entry['connection']->close();
            }

            MailService::refresh();
            Legal::refresh();
            foreach(array_keys($this->rooms) as $roomId){
                if(!isset($this->rooms[$roomId]))
                    continue;
                if(!$this->rooms[$roomId]['connections']){
                    $this->roomRepository->saveVideoState($roomId, $this->position($roomId), false);
                    unset($this->rooms[$roomId]);
                    continue;
                }
                $room = $this->roomRepository->getRoom($roomId);
                $sessions = [];
                foreach($this->rooms[$roomId]['connections'] as $id){
                    $entry = $this->connections[$id];
                    $sessions[$id] = [$entry['member']['id'], $entry['session_hash']];
                }
                $active = $this->memberRepository->activeMembers($roomId, $sessions);
                foreach($this->rooms[$roomId]['connections'] as $id){
                    if(!isset($this->connections[$id]))
                        continue;
                    $entry = $this->connections[$id];
                    $member = $active[$id] ?? null;
                    if(!$room || !$member || !$this->canJoin($room, $member, !empty($entry['inspection'])))
                        $this->reject($entry['connection'], 'Комната или участник заблокированы.');
                    else $this->connections[$id]['member'] = $member + ['inspection' => !empty($entry['inspection'])];
                }
                if(!isset($this->rooms[$roomId]) || !$this->rooms[$roomId]['connections'])
                    continue;
                $this->rooms[$roomId]['room'] = $room ?: $this->rooms[$roomId]['room'];
                $this->updateWait($roomId);
                $state = &$this->rooms[$roomId];
                $position = $this->position($roomId);
                if($state['playing'] && ($now - $state['saved'] >= 10 || ($state['duration'] !== null && $position >= $state['duration']))){
                    if($state['duration'] !== null && $position >= $state['duration'])
                        $state['playing'] = false;
                    $state['position'] = $position;
                    $state['time'] = $now;
                    $this->roomRepository->saveVideoState($roomId, $position, $state['playing']);
                    $state['saved'] = $now;
                }
                unset($state);
                $this->broadcast($roomId, $this->state($roomId));
                $this->publishMembers($roomId);
                $this->publishModeration($roomId);
            }

            foreach($this->rate as $id => $rate){
                if($rate['blocked'] < $now && (!$rate['times'] || $now - end($rate['times']) > 60))
                    unset($this->rate[$id]);
            }
        }catch(\Throwable $e){
            Logger::exception($e);
            db::resetConnection();
            // При потере доступа к БД нельзя продолжать принимать действия без проверки прав.
            foreach($this->connections as $entry)
                $this->reject($entry['connection'], 'База данных временно недоступна.');
        }

    }

    public function stop(): void{

        Logger::write('system', 'workerman_stopped');
        foreach(array_keys($this->rooms) as $id){
            try{
                $this->roomRepository->saveVideoState($id, $this->position($id), false);
            }catch(\Throwable $e){
                Logger::exception($e);
            }
        }
    }
}
