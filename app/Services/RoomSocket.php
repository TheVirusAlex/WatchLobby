<?php

namespace App\Services;

use App\Core\Database as db;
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
    }

    public function connect(TcpConnection $connection): void{
        $connection->maxPackageSize = 8192;
        $this->connections[$connection->id] = ['connection' => $connection, 'member' => null, 'session_hash' => null, 'last' => microtime(true), 'events' => []];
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
        $connection->close(json_encode(['type' => 'fatal', 'error' => $error], JSON_UNESCAPED_UNICODE));
    }

    private function canJoin(array $room, array $member): bool{
        return \App\Utils\VideoSource::enabled($room['video_provider'] ?? 'direct') && $this->roomRepository->isAvailable($room) && $member['status'] === 'approved' && !$member['user_banned'] && !$member['user_deleted'] && ($room['allow_guests'] || $member['user_id'] !== null);
    }

    private function isOwner(array $room, array $member): bool{
        return $member['user_id'] !== null && (int)$member['user_id'] === (int)$room['owner_id'];
    }

    private function canModerate(array $room, array $member): bool{
        return $this->isOwner($room, $member) || $member['role'] === 'moderator';
    }

    private function members(int $roomId): array{
        $members = [];
        foreach($this->rooms[$roomId]['connections'] ?? [] as $id){
            $member = $this->connections[$id]['member'] ?? null;
            if($member)
                $members[(int)$member['id']] = ['id' => (int)$member['id'], 'login' => $member['login'], 'avatar' => $member['avatar'] ?? null, 'role' => $this->isOwner($this->rooms[$roomId]['room'], $member) ? 'owner' : $member['role'], 'muted' => (bool)$member['muted']];
        }
        return $members;
    }

    private function position(int $roomId): float{
        $state = $this->rooms[$roomId];
        $position = $state['position'] + ($state['playing'] ? max(0, microtime(true) - $state['time']) : 0);
        return min($state['duration'] ?? 10000000, max(0, $position));
    }

    private function state(int $roomId): array{
        return ['type' => 'state', 'position' => $this->position($roomId), 'playing' => $this->rooms[$roomId]['playing']];
    }

    private function publishMembers(int $roomId): void{
        $this->broadcast($roomId, ['type' => 'members', 'members' => array_values($this->members($roomId))]);
    }

    private function publishModeration(int $roomId): void{
        $pending = $this->memberRepository->pending($roomId);
        $banned = $this->memberRepository->listBanned($roomId);
        foreach($this->rooms[$roomId]['connections'] ?? [] as $id){
            $entry = $this->connections[$id];
            if($this->canModerate($this->rooms[$roomId]['room'], $entry['member']))
                $this->send($entry['connection'], ['type' => 'moderation', 'pending' => $pending, 'banned' => $banned]);
        }
    }

    private function join(TcpConnection $connection, array $data): void{

        $member = $this->memberRepository->consumeTicket(is_string($data['ticket'] ?? null) ? $data['ticket'] : '');
        $room = $member ? $this->roomRepository->getRoom((int)$member['room_id']) : false;

        if(!$room || !$this->canJoin($room, $member) || !\App\Utils\Legal::accepted(\App\Utils\Legal::actor($member))){
            $this->reject($connection, 'Доступ к комнате запрещён.');
            return;
        }

        $roomId = (int)$room['id'];
        $members = $this->members($roomId);
        $limit = min((int)$room['max_participants'], $room['owner_premium'] ? 10 : 3);
        // Одно место остаётся владельцу, даже если он ещё не подключён.
        $ownerPresent = in_array('owner', array_column($members, 'role'), true);
        $available = !$ownerPresent && !$this->isOwner($room, $member) ? $limit - 1 : $limit;
        if(!isset($members[(int)$member['id']]) && count($members) >= $available){
            $this->reject($connection, 'Комната заполнена.');
            return;
        }

        if(!isset($this->rooms[$roomId])){
            $this->rooms[$roomId] = ['room' => $room, 'connections' => [], 'position' => (float)$room['video_position'], 'playing' => false, 'time' => microtime(true), 'saved' => microtime(true), 'duration' => null];
        }

        $this->connections[$connection->id]['member'] = $member;
        $this->connections[$connection->id]['session_hash'] = $member['session_hash'];
        $this->rooms[$roomId]['connections'][$connection->id] = $connection->id;
        $this->send($connection, ['type' => 'joined', 'self' => (int)$member['id'], 'owner' => $this->isOwner($room, $member), 'moderator' => $this->canModerate($room, $member), 'history' => $this->messageRepository->history($roomId), 'video_url' => $room['video_url'], 'video_provider' => $room['video_provider'] ?? 'direct']);
        $this->send($connection, $this->state($roomId));
        $this->publishMembers($roomId);
        $this->publishModeration($roomId);

    }

    private function chat(TcpConnection $connection, array $member, array $data): void{

        if($member['muted'])
            throw new \DomainException('Вы временно не можете писать в чат.');

        $text = is_string($data['text'] ?? null) ? trim($data['text']) : '';
        if(!preg_match('/^.{1,500}$/usD', $text))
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
        $this->broadcast((int)$member['room_id'], ['type' => 'chat', 'message' => $message]);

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

        if($action !== 'kick')
            $this->memberRepository->moderate($roomId, $id, $action);

        foreach($this->rooms[$roomId]['connections'] ?? [] as $connectionId){
            if((int)$this->connections[$connectionId]['member']['id'] !== $id)
                continue;
            if(in_array($action, ['kick', 'ban', 'tempban'], true))
                $this->reject($this->connections[$connectionId]['connection'], 'Вы отключены модератором.');
            else{
                $fresh = $this->memberRepository->get($id);
                $this->connections[$connectionId]['member'] = $fresh;
                $this->send($this->connections[$connectionId]['connection'], ['type' => 'permissions', 'owner' => false, 'moderator' => $fresh['role'] === 'moderator']);
            }
        }

        $this->publishMembers($roomId);
        $this->publishModeration($roomId);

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

            $member = $this->memberRepository->get((int)$entry['member']['id']);
            $room = $member ? $this->roomRepository->getRoom((int)$member['room_id']) : false;
            if(!$room || !$this->canJoin($room, $member) || !$this->memberRepository->validSession($entry['session_hash'])){
                $this->reject($connection, 'Доступ к комнате прекращён.');
                return;
            }
            $entry['member'] = $member;
            $roomId = (int)$room['id'];
            $this->rooms[$roomId]['room'] = $room;

            switch($type){
                case 'chat':
                    $this->chat($connection, $member, $data);
                    break;
                case 'video':
                    if(!$this->canModerate($room, $member))
                        throw new \DomainException('Управлять видео может только владелец или модератор.');
                    $this->video($roomId, $data);
                    break;
                case 'moderate':
                    $this->moderate($room, $member, $data);
                    break;
                default:
                    throw new \DomainException('Неизвестная команда.');
            }

        }catch(\DomainException|\JsonException $e){
            $this->send($connection, ['type' => 'error', 'error' => $e->getMessage()]);
        }catch(\Throwable $e){
            error_log((string)$e);
            db::resetConnection();
            $this->reject($connection, 'Ошибка сервера комнаты.');
        }

    }

    public function disconnect(TcpConnection $connection): void{

        $member = $this->connections[$connection->id]['member'] ?? null;
        unset($this->connections[$connection->id]);
        if(!$member)
            return;

        $roomId = (int)$member['room_id'];
        if(!isset($this->rooms[$roomId]))
            return;
        unset($this->rooms[$roomId]['connections'][$connection->id]);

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
            error_log((string)$e);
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
                if($now - $entry['last'] > ($entry['member'] ? 45 : 10))
                    $entry['connection']->close();
            }

            foreach(array_keys($this->rooms) as $roomId){
                if(!isset($this->rooms[$roomId]))
                    continue;
                if(!$this->rooms[$roomId]['connections']){
                    $this->roomRepository->saveVideoState($roomId, $this->position($roomId), false);
                    unset($this->rooms[$roomId]);
                    continue;
                }
                $room = $this->roomRepository->getRoom($roomId);
                foreach($this->rooms[$roomId]['connections'] as $id){
                    if(!isset($this->connections[$id]))
                        continue;
                    $entry = $this->connections[$id];
                    $member = $this->memberRepository->get((int)$entry['member']['id']);
                    if(!$room || !$member || !$this->canJoin($room, $member) || !$this->memberRepository->validSession($entry['session_hash']) || !\App\Utils\Legal::accepted(\App\Utils\Legal::actor($member)))
                        $this->reject($entry['connection'], 'Комната или участник заблокированы.');
                    else
                        $this->connections[$id]['member'] = $member;
                }
                if(!isset($this->rooms[$roomId]) || !$this->rooms[$roomId]['connections'])
                    continue;
                $this->rooms[$roomId]['room'] = $room ?: $this->rooms[$roomId]['room'];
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
            error_log((string)$e);
            db::resetConnection();
            // При потере доступа к БД нельзя продолжать принимать действия без проверки прав.
            foreach($this->connections as $entry)
                $this->reject($entry['connection'], 'База данных временно недоступна.');
        }

    }

    public function stop(): void{
        foreach(array_keys($this->rooms) as $id){
            try{
                $this->roomRepository->saveVideoState($id, $this->position($id), false);
            }catch(\Throwable $e){
                error_log((string)$e);
            }
        }
    }

}
