<?php

namespace App\Utils;

final class LogFormatter{

    public const CHANNELS = [
        'admin' => 'Администрация',
        'auth' => 'Авторизация',
        'security' => 'Безопасность',
        'errors' => 'Ошибки',
        'system' => 'Система',
        'mail' => 'Почта'
    ];
    private const EVENTS = [
        'registration_pending' => 'Регистрация ожидает подтверждения', 'email_code_requested' => 'Запрошен код почты', 'email_code_verified' => 'Код почты подтверждён', 'email_code_denied' => 'Код почты отклонён', 'email_rate_limited' => 'Превышен лимит запросов почты', 'email_sent' => 'Письмо принято SMTP', 'email_delivery_failed' => 'Ошибка отправки письма', 'password_reset_completed' => 'Пароль восстановлен', 'audit' => 'Административное действие', 'account_changed' => 'Изменение аккаунта', 'journal_read' => 'Просмотр журнала',
        'registered' => 'Регистрация', 'registration_denied' => 'Регистрация отклонена', 'login_success' => 'Успешный вход', 'login_failed' => 'Неудачный вход', 'login_denied' => 'Вход запрещён', 'logout' => 'Выход из аккаунта',
        'http_denied' => 'HTTP-доступ запрещён', 'admin_action_denied' => 'Административное действие запрещено', 'room_password_failed' => 'Неверный пароль комнаты', 'socket_rejected' => 'Подключение отклонено', 'socket_denied' => 'Действие WebSocket запрещено', 'socket_origin_denied' => 'Недопустимый источник WebSocket',
        'exception' => 'Исключение', 'fatal' => 'Критическая ошибка PHP', 'php_warning' => 'Предупреждение PHP', 'client_error' => 'Ошибка браузера', 'workerman_started' => 'Workerman запущен', 'workerman_stopped' => 'Workerman остановлен',
        'http' => 'HTTP-запрос', 'query' => 'Запрос к БД', 'created' => 'Создание комнаты', 'deleted' => 'Удаление комнаты', 'joined' => 'Подключение к комнате', 'disconnected' => 'Отключение', 'chat_created' => 'Сообщение в чате', 'source_changed' => 'Смена источника видео', 'playback_command' => 'Управление видео', 'moderated' => 'Модерация комнаты', 'join_requested' => 'Запрос на вход', 'room_opened' => 'Открытие комнаты', 'report_created' => 'Отправка жалобы', 'profile_updated' => 'Обновление профиля', 'profile_visibility' => 'Видимость профиля', 'cookie_choice' => 'Настройки cookies', 'documents_accepted' => 'Принятие документов'
    ];
    private const VALUES = [
        'register' => 'Регистрация',
        'legacy' => 'Подтверждение старого аккаунта',
        'reset' => 'Восстановление пароля',
        'expired_or_limited' => 'Просрочено или превышен лимит',
        'invalid' => 'Недействительный код',
        'user' => 'Пользователь',
        'admin' => 'Администратор',
        'sysadmin' => 'Системный администратор',
        'room' => 'Комната',
        'report' => 'Жалоба',
        'guest' => 'Гость',
        'member' => 'Участник',
        'true' => 'Да',
        'false' => 'Нет',
        'banned' => 'Заблокирован',
        'deleted' => 'Удалён',
        'legal' => 'Документы не приняты',
        'validation' => 'Ошибка проверки данных',
        'duplicate' => 'Дублирующиеся данные',
        'pending' => 'Ожидает',
        'approved' => 'Одобрено',
        'rejected' => 'Отклонено',
        'upheld' => 'Подтверждено',
        'reviewing' => 'На рассмотрении',
        'new' => 'Новая',
        'in_review' => 'На рассмотрении'
    ];

    public static function action(array $row): string{

        $action = (string)($row['action'] ?? '');
        if(($row['event'] ?? '') === 'account_changed'){
            $action = 'user:' . $action . ':' . ($row['result'] ?? '');
        }
        $parts = explode(':', $action);
        $key = implode(':', array_slice($parts, 0, 2));
        $value = $parts[2] ?? '';
        return match ($key){
            'user:ban' => $value === 'false' ? 'Разблокировка пользователя' : 'Блокировка пользователя',
            'user:delete', 'user:self_delete' => 'Удаление аккаунта',
            'user:role' => 'Изменение роли: ' . (self::VALUES[$value] ?? $value),
            'user:premium' => 'Выдача / продление Premium (' . $value . ' мес.)',
            'user:premium_remove' => 'Снятие Premium',
            'room:ban' => 'Блокировка комнаты', 'room:unban' => 'Разблокировка комнаты', 'room:inspect' => 'Проверка приватной комнаты', 'room:delete' => 'Удаление комнаты',
            'report:delete' => 'Удаление жалобы', 'report:ban' => 'Блокировка по жалобе',
            default => str_starts_with($key, 'report:') ? 'Статус жалобы: ' . (self::VALUES[$parts[1]] ?? $parts[1]) : (self::CHANNELS[$action] ?? self::VALUES[$action] ?? $action),
        };
    }

    public static function title(array $row): string{

        $event = (string)($row['event'] ?? '');
        return in_array($event, ['audit', 'account_changed'], true) && !empty($row['action']) ? self::action($row) : (self::EVENTS[$event] ?? ($event ?: 'Неизвестное событие'));
    }

    public static function time($value): string{

        if(!is_string($value) || $value === '') return '—';
        try{
            return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'))->format('d.m.Y H:i:s');
        }
        catch(\Exception $e){
            return $value;
        }
    }

    public static function details(array $row): array{

        $labels = [
            'target_id' => 'Объект',
            'target_type' => 'Тип объекта',
            'room_id' => 'ID комнаты',
            'member_id' => 'ID участника',
            'message_id' => 'ID сообщения',
            'report_id' => 'ID жалобы',
            'guest_ref' => 'Идентификатор гостя',
            'request_id' => 'ID запроса',
            'action' => 'Действие',
            'result' => 'Результат / параметр',
            'status' => 'Статус',
            'method' => 'HTTP-метод',
            'route' => 'Маршрут',
            'user_agent' => 'Браузер',
            'error_type' => 'Тип ошибки',
            'file' => 'Файл',
            'line' => 'Строка',
            'sqlstate' => 'Код ошибки',
            'duration_ms' => 'Время выполнения, мс',
            'provider' => 'Источник видео',
            'choice' => 'Выбор',
            'months' => 'Срок, мес.',
            'connection_id' => 'ID подключения',
            'old_role' => 'Прежняя роль',
            'new_role' => 'Новая роль',
            'old_premium_date' => 'Прежняя дата Premium',
            'new_premium_date' => 'Новая дата Premium'
        ];
        $details = [];
        foreach($row as $key => $value){
            if(in_array($key, ['time', 'event', 'ip', 'user_id', 'admin_id'], true) || $value === null || $value === '')
                continue;
            if($key === 'action'){
                if(in_array($row['event'] ?? '', ['audit', 'account_changed'], true)) continue;
                $value = self::action($row);
            }
            if($key === 'target_id'){
                $type = $row['target_type'] ?? (($row['event'] ?? '') === 'account_changed' ? 'user' : '');
                $value = (self::VALUES[$type] ?? $type) . ' №' . $value;
            }
            if($key === 'target_type' && isset($row['target_id'])) continue;
            if($key === 'result' && ($row['event'] ?? '') === 'account_changed') continue;
            if($key === 'new_role' && ($row['old_role'] ?? null) === $value) continue;
            if(!is_scalar($value))
                $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if(is_bool($value)) $value = $value ? 'Да' : 'Нет';
            $details[$labels[$key] ?? $key] = self::VALUES[(string)$value] ?? (string)$value;
        }
        return $details;
    }
}
