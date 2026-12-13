#!/usr/bin/env bash
# WatchLobby — интерактивный установщик для Ubuntu 24.04 LTS.
# Запуск: sudo bash Builder.sh
set -Eeuo pipefail
if [[ ${1:-} == --help || ${1:-} == -h ]]; then
    printf '%s\n' 'WatchLobby Builder — Ubuntu 24.04 LTS' 'Запуск: sudo bash Builder.sh' 'Новая установка'
    exit 0
fi
[[ $# -eq 0 ]] || { printf '%s\n' 'Неизвестный аргумент. Используйте --help.' >&2; exit 2; }
umask 077
export LC_ALL=C.UTF-8

REPO='https://github.com/TheVirusAlex/WatchLobby.git'
PHP_VERSION=8.3
STEP='предварительная проверка'
TMP=''
DEST=''
WEB_CONF=''
WEB_LINK=''
WEB_ACTIVE=0
SUCCESS=0

info(){ printf '\n[+] %s\n' "$*"; }
warn(){ printf '[!] %s\n' "$*" >&2; }
fail(){ printf '[ОШИБКА] %s\n' "$*" >&2; exit 1; }
ask(){ local answer; read -r -p "$1 [$2]: " answer </dev/tty; printf '%s' "${answer:-$2}"; }
yes(){ local answer; read -r -p "$1 [y/N]: " answer </dev/tty; [[ "$answer" =~ ^([yY]|[yY][eE][sS]|[дД]|[дД][аА])$ ]]; }
secret(){ local answer; read -r -s -p "$1: " answer </dev/tty; printf '\n' >/dev/tty; printf '%s' "$answer"; }
cleanup(){
    local rc=$?
    trap - EXIT
    if (( SUCCESS == 0 && rc != 0 )); then
        warn "Установка прервана на этапе: $STEP (код $rc)."
        # Убираем только созданный нами виртуальный хост, если он ещё не активирован.
        if (( WEB_ACTIVE == 0 )); then
            [[ -z "$WEB_LINK" ]] || rm -f -- "$WEB_LINK"
            [[ -z "$WEB_CONF" ]] || rm -f -- "$WEB_CONF"
        fi
        warn 'Уже созданные БД, файлы и системные службы сохранены для диагностики. Автоматического удаления данных нет.'
        [[ -z "$DEST" ]] || warn "Каталог экземпляра: $DEST"
    fi
    [[ -z "$TMP" ]] || rm -rf -- "$TMP"
    exit "$rc"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'warn "Неудачная команда на строке $LINENO (этап: $STEP)"' ERR

[[ ${EUID:-$(id -u)} -eq 0 ]] || fail 'Запустите через sudo bash Builder.sh.'
[[ -r /etc/os-release ]] || fail 'Не удалось определить ОС.'
# shellcheck disable=SC1091
source /etc/os-release
[[ "$ID" == ubuntu && "$VERSION_ID" == 24.04 ]] || fail 'Поддерживается только Ubuntu 24.04 LTS.'
[[ -d /run/systemd/system ]] || fail 'Необходим запущенный systemd (обычный VPS или виртуальная машина).'
[[ -r /dev/tty ]] || fail 'Нужен интерактивный терминал.'
command -v flock >/dev/null || fail 'Не найден flock (util-linux).'
exec 9>/run/lock/watchlobby-builder.lock
flock -n 9 || fail 'Другой экземпляр установщика уже работает.'
TMP=$(mktemp -d /tmp/watchlobby-builder.XXXXXXXX)

printf '\n=======================================\n  WatchLobby — установка на сервер\n=======================================\n'
INSTANCE=$(ask 'Имя экземпляра (латиница, цифры, дефис)' 'watchlobby')
[[ "$INSTANCE" =~ ^[a-z][a-z0-9-]{1,23}$ ]] || fail 'Некорректное имя экземпляра.'
APP_USER="wl_${INSTANCE//-/_}"
APP_GROUP="$APP_USER"
DEST="/var/www/$INSTANCE"
WS_UNIT="${INSTANCE}-websocket.service"
MAIL_UNIT="${INSTANCE}-mail.service"
MAIL_TIMER="${INSTANCE}-mail.timer"
CLEAN_UNIT="${INSTANCE}-cleanup.service"
CLEAN_TIMER="${INSTANCE}-cleanup.timer"
POOL="/etc/php/$PHP_VERSION/fpm/pool.d/$INSTANCE.conf"
FPM_SOCKET="/run/php/$INSTANCE.sock"
DOMAIN=$(ask 'Домен (без https:// и пути)' 'watchlobby.example.com')
DOMAIN=${DOMAIN,,}
[[ "$DOMAIN" =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$ && ${#DOMAIN} -le 253 ]] || fail 'Укажите корректное доменное имя.'
DB_NAME=$(ask 'Название новой базы MySQL' 'WatchLobby')
DB_USER=$(ask 'Новый пользователь MySQL' "${APP_USER}")
[[ "$DB_NAME" =~ ^[a-zA-Z][a-zA-Z0-9]{0,47}$ ]] || fail 'Имя БД: только латинские буквы и цифры (без подчёркивания).'
[[ "$DB_USER" =~ ^[a-zA-Z][a-zA-Z0-9_]{0,30}$ ]] || fail 'Некорректное имя пользователя MySQL.'
WS_PORT=$(ask 'Локальный порт WebSocket' '8787')
[[ "$WS_PORT" =~ ^[1-9][0-9]{3,4}$ ]] && (( WS_PORT >= 1024 && WS_PORT <= 65535 )) || fail 'Некорректный порт.'
printf '\n1. Apache2\n2. Nginx\n'
case $(ask 'Веб-сервер' '1') in
    1|apache|apache2) WEB=apache2 ;;
    2|nginx) WEB=nginx ;;
    *) fail 'Выберите 1 или 2.' ;;
esac
WANT_SSL=0
ACME_EMAIL=''
if yes 'Выпустить HTTPS-сертификат Let’s Encrypt?'; then
    WANT_SSL=1
    ACME_EMAIL=$(ask 'Email для уведомлений Let’s Encrypt' '')
    [[ "$ACME_EMAIL" =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]] || fail 'Некорректный email.'
else
    warn 'HTTP не шифрует пароли и сессии. Для публичного запуска настоятельно рекомендуется HTTPS.'
    yes 'Продолжить без HTTPS (например, за внешним TLS-прокси)?' || exit 0
fi
WANT_MAIL=0
if yes 'Подключить существующий SMTP-сервер?'; then WANT_MAIL=1; fi
YOUTUBE=false
VK=false
if yes 'Включить YouTube?'; then YOUTUBE=true; fi
if yes 'Включить VK Видео?'; then VK=true; fi
BRANCH=$(ask 'Git-ветка (пусто = ветка по умолчанию)' '')
if [[ -n "$BRANCH" ]]; then
    [[ "$BRANCH" =~ ^[a-zA-Z0-9][a-zA-Z0-9._/-]*$ && "$BRANCH" != *..* ]] || fail 'Некорректная ветка.'
fi
LOCAL_SOURCE=''
if yes 'Использовать локальный Git-репозиторий вместо GitHub?'; then
    LOCAL_SOURCE=$(ask 'Абсолютный путь к доступному Git-репозиторию' '')
    [[ "$LOCAL_SOURCE" == /* && -d "$LOCAL_SOURCE" ]] || fail 'Каталог не найден.'
fi
SCHEMA=$(ask 'Путь к доверенному SQL-файлу структуры (пусто = встроенная схема)' '')
if [[ -n "$SCHEMA" ]]; then
    [[ -f "$SCHEMA" && -r "$SCHEMA" ]] || fail 'SQL-файл не найден.'
    SCHEMA=$(realpath -- "$SCHEMA")
    warn 'Используйте только проверенный дамп структуры без персональных данных и команд для других БД.'
fi

if [[ "$WEB" == apache2 ]]; then
    WEB_CONF="/etc/apache2/sites-available/$INSTANCE.conf"
    WEB_LINK="/etc/apache2/sites-enabled/$INSTANCE.conf"
    OTHER=nginx
else
    WEB_CONF="/etc/nginx/sites-available/$INSTANCE.conf"
    WEB_LINK="/etc/nginx/sites-enabled/$INSTANCE.conf"
    OTHER=apache2
fi
# Не позволяем обработчику ошибок удалить существующие конфигурации.
CANDIDATE_CONF="$WEB_CONF"; CANDIDATE_LINK="$WEB_LINK"; WEB_CONF=''; WEB_LINK=''
for path in "$DEST" "$POOL" "$CANDIDATE_CONF" "$CANDIDATE_LINK" "/etc/systemd/system/$WS_UNIT" "/etc/systemd/system/$MAIL_UNIT" "/etc/systemd/system/$MAIL_TIMER" "/etc/systemd/system/$CLEAN_UNIT" "/etc/systemd/system/$CLEAN_TIMER" "/var/www/$INSTANCE-acme"; do
    [[ ! -e "$path" && ! -L "$path" ]] || fail "Уже существует: $path. Установщик не обновляет существующие экземпляры."
done
if (( WANT_SSL )); then
    [[ ! -e "/etc/letsencrypt/renewal/$DOMAIN.conf" && ! -e "/etc/letsencrypt/live/$DOMAIN" && ! -e "/etc/letsencrypt/renewal-hooks/deploy/$INSTANCE-reload.sh" ]] || fail "Уже существует конфигурация сертификата или hook. Не изменяю чужие сертификаты."
fi
! getent passwd "$APP_USER" >/dev/null || fail "Системный пользователь $APP_USER уже существует."
! getent group "$APP_GROUP" >/dev/null || fail "Системная группа $APP_GROUP уже существует."
if systemctl is-active --quiet "$OTHER"; then
    fail "$OTHER уже запущен. Не останавливаю чужой веб-сервер автоматически. Выберите его или освободите порты вручную."
fi
command -v ss >/dev/null || fail 'Не найдена утилита ss.'
[[ -z $(ss -H -ltn "sport = :$WS_PORT") ]] || fail "Порт $WS_PORT уже занят."
if ! systemctl is-active --quiet "$WEB"; then
    [[ -z $(ss -H -ltn 'sport = :80 or sport = :443') ]] || fail 'Порт 80 или 443 уже занят другим процессом.'
fi
# Проверка уже настроенных имён серверов (не изменяем существующие виртуальные хосты).
if [[ -d /etc/$WEB/sites-enabled ]]; then
    if grep -RsiF -- "$DOMAIN" "/etc/$WEB/sites-enabled" >/dev/null 2>&1; then
        fail "Домен $DOMAIN уже упоминается в активных конфигурациях $WEB. Проверьте вручную."
    fi
fi
printf '\nКаталог: %s\nДомен: %s\nВеб-сервер: %s\nБаза: %s\nWebSocket: 127.0.0.1:%s\nHTTPS: %s\nSMTP: %s\n' "$DEST" "$DOMAIN" "$WEB" "$DB_NAME" "$WS_PORT" "$WANT_SSL" "$WANT_MAIL"
yes 'Начать установку (создание новых ресурсов и установка недостающих пакетов)?' || exit 0

LOG=$(mktemp "/var/log/watchlobby-builder-$INSTANCE.XXXXXXXX.log")
chmod 0600 "$LOG"
exec > >(tee -a "$LOG") 2>&1
info "Журнал установки: $LOG"

STEP='установка системных зависимостей'
info "$STEP"
export DEBIAN_FRONTEND=noninteractive
packages=(git curl ca-certificates unzip openssl acl mysql-server mysql-client composer
    php8.3-cli php8.3-fpm php8.3-mysql php8.3-gd php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-opcache)
if [[ "$WEB" == apache2 ]]; then packages+=(apache2); else packages+=(nginx); fi
if (( WANT_SSL )); then packages+=(certbot); fi
missing=()
for package in "${packages[@]}"; do
    [[ $(dpkg-query -W -f='${Status}' "$package" 2>/dev/null || true) == 'install ok installed' ]] || missing+=("$package")
done
if (( ${#missing[@]} )); then
    apt-get update
    apt-get install -y --no-install-recommends "${missing[@]}"
else
    info 'Все системные пакеты уже установлены.'
fi
PHP=/usr/bin/php8.3
[[ -x "$PHP" ]] || fail 'PHP 8.3 не найден.'
"$PHP" -r 'foreach (["pdo_mysql","gd","fileinfo","mbstring","openssl","pcntl","posix","sockets"] as $e) { if (!extension_loaded($e)) {fwrite(STDERR,"Missing PHP extension: $e\n"); exit(1);} }'
command -v composer >/dev/null || fail 'Composer не найден.'
systemctl enable --now mysql
systemctl enable --now "php$PHP_VERSION-fpm"

STEP='проверка MySQL'
# По умолчанию Ubuntu использует локальную авторизацию root через unix socket.
ADMIN=(mysql --protocol=socket -uroot)
if ! "${ADMIN[@]}" -Nse 'SELECT 1' >/dev/null 2>&1; then
    ADMIN_NAME=$(ask 'Администратор MySQL' 'root')
    [[ "$ADMIN_NAME" =~ ^[a-zA-Z0-9_]+$ ]] || fail 'Некорректное имя администратора.'
    ADMIN_PASS=$(secret 'Пароль администратора MySQL')
    # Экранирование значения для клиентского конфигурационного файла.
    escaped=${ADMIN_PASS//\\/\\\\}; escaped=${escaped//\"/\\\"}
    printf '[client]\nuser=%s\npassword="%s"\nprotocol=socket\n' "$ADMIN_NAME" "$escaped" > "$TMP/admin.cnf"
    unset ADMIN_PASS escaped
    ADMIN=(mysql "--defaults-file=$TMP/admin.cnf")
    "${ADMIN[@]}" -Nse 'SELECT 1' >/dev/null || fail 'Не удалось подключиться к MySQL.'
fi
MYSQL_VERSION=$("${ADMIN[@]}" -Nse 'SELECT VERSION()')
[[ "$MYSQL_VERSION" == 8.* && "$MYSQL_VERSION" != *MariaDB* ]] || fail "Нужен MySQL 8, обнаружено: $MYSQL_VERSION."
[[ $("${ADMIN[@]}" -Nse "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$DB_NAME'") == 0 ]] || fail 'База с таким именем уже существует; данные не затронуты.'
[[ $("${ADMIN[@]}" -Nse "SELECT COUNT(*) FROM mysql.user WHERE User='$DB_USER'") == 0 ]] || fail 'Пользователь MySQL уже существует; выберите другое имя.'

STEP='получение проекта и Composer'
info "$STEP"
useradd --system --user-group --home-dir "$DEST" --no-create-home --shell /usr/sbin/nologin "$APP_USER"
install -d -m 0755 -o "$APP_USER" -g "$APP_GROUP" "$DEST"
# Git и Composer не исполняются с root-привилегиями.
source_repo=${LOCAL_SOURCE:-$REPO}
clone_options=(--depth 1 --no-tags)
[[ -z "$BRANCH" ]] || clone_options+=(--branch "$BRANCH")
runuser -u "$APP_USER" -- git -c core.hooksPath=/dev/null clone "${clone_options[@]}" -- "$source_repo" "$DEST"
[[ -f "$DEST/public/index.php" && -f "$DEST/app/Core/Database.php" && -f "$DEST/websocket/server.php" ]] || fail 'Структура репозитория не соответствует WatchLobby.'
[[ -z $(find "$DEST" -path "$DEST/.git" -prune -o -type l -print -quit) ]] || fail 'В репозитории найдены символьные ссылки. Проверьте их вручную.'
for filename in db.php websocket.php mail.php; do
    [[ ! -e "$DEST/config/$filename" ]] || fail "В Git уже находится config/$filename. Удалите личные конфиги из публичного репозитория и проверьте секреты."
done
if [[ ! -f "$DEST/composer.json" ]]; then
    warn 'composer.json отсутствует. Создаю совместимый манифест по предоставленной версии WatchLobby.'
    cat > "$DEST/composer.json" <<'JSON'
{
    "name": "watchlobby/watchlobby",
    "require": {
        "php": ">=8.3",
        "ext-pdo_mysql": "*",
        "ext-gd": "*",
        "ext-fileinfo": "*",
        "ext-openssl": "*",
        "ext-mbstring": "*",
        "workerman/workerman": "^5.0",
        "phpmailer/phpmailer": "^6.10"
    },
    "autoload": {"psr-4": {"App\\": "app/"}}
}
JSON
    chown "$APP_USER:$APP_GROUP" "$DEST/composer.json"
fi
# Composer использует PHP 8.3 даже если в ОС выбран другой PHP по умолчанию.
install -d -m 0700 -o "$APP_USER" -g "$APP_GROUP" "$DEST/.composer-builder"
composer_run(){ runuser -u "$APP_USER" -- env COMPOSER_HOME="$DEST/.composer-builder" "$PHP" "$(command -v composer)" --working-dir="$DEST" --no-interaction --no-plugins --no-scripts "$@"; }
if [[ ! -f "$DEST/composer.lock" ]]; then warn 'composer.lock отсутствует: зависимости будут разрешены заново.'; fi
composer_run install --no-dev --prefer-dist --optimize-autoloader
composer_run check-platform-reqs --no-dev
composer_run audit --no-dev
runuser -u "$APP_USER" -- "$PHP" -r 'require $argv[1]; foreach (["Workerman\\Worker","PHPMailer\\PHPMailer\\PHPMailer","App\\Services\\RoomSocket"] as $class) if (!class_exists($class)) {fwrite(STDERR,"Missing class: $class\n"); exit(1);}' "$DEST/vendor/autoload.php" || fail 'Проверьте манифест и PSR-4 автозагрузку проекта.'
rm -rf -- "$DEST/.composer-builder"
COMMIT=$(git -c safe.directory="$DEST" -C "$DEST" rev-parse HEAD)

STEP='создание базы и конфигураций'
info "$STEP"
DB_PASS=$(openssl rand -hex 32)
MAIL_KEY=$(openssl rand -hex 32)
# Имя базы/пользователя проверены выше, пароль состоит только из hex.
"${ADMIN[@]}" <<SQL
CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASS';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON \`$DB_NAME\`.* TO '$DB_USER'@'127.0.0.1';
SQL
printf '[client]\nhost=127.0.0.1\nport=3306\nuser=%s\npassword=%s\nprotocol=tcp\n' "$DB_USER" "$DB_PASS" > "$TMP/app.cnf"
if [[ -z "$SCHEMA" ]]; then
    SCHEMA="$TMP/schema.sql"
    cat > "$SCHEMA" <<'WATCHLOBBY_SCHEMA'

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;




CREATE TABLE `admin_actions` (
  `id` bigint UNSIGNED NOT NULL,
  `admin_id` int UNSIGNED NOT NULL,
  `action` varchar(60) NOT NULL,
  `target_type` varchar(20) NOT NULL,
  `target_id` bigint UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `email_outbox` (
  `id` bigint UNSIGNED NOT NULL,
  `flow_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payload` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `email_rate_limits` (
  `bucket` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `hits` int UNSIGNED NOT NULL,
  `expires_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `email_verifications` (
  `flow_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `purpose` enum('register','legacy','reset') NOT NULL,
  `email` varchar(255) NOT NULL,
  `user_id` int UNSIGNED DEFAULT NULL,
  `auth_version` int UNSIGNED DEFAULT NULL,
  `code_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `attempts` smallint UNSIGNED NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `registration_login` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `legal_acceptances` (
  `id` bigint UNSIGNED NOT NULL,
  `actor_key` varchar(66) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `document_id` bigint UNSIGNED NOT NULL,
  `accepted_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `acceptance_type` enum('accepted','acknowledged') NOT NULL DEFAULT 'accepted',
  `age_confirmed` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `legal_documents` (
  `id` bigint UNSIGNED NOT NULL,
  `document_type` varchar(30) NOT NULL,
  `content_hash` char(64) NOT NULL,
  `content` mediumtext NOT NULL,
  `effective_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `messages` (
  `id` bigint UNSIGNED NOT NULL,
  `room_id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED DEFAULT NULL,
  `guest_token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `guest_name` varchar(50) DEFAULT NULL,
  `text` text NOT NULL,
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `reports` (
  `id` bigint UNSIGNED NOT NULL,
  `reporter_user_id` int UNSIGNED DEFAULT NULL,
  `reporter_guest_hash` char(64) DEFAULT NULL,
  `target_type` enum('room','user','guest') NOT NULL,
  `target_id` bigint UNSIGNED NOT NULL,
  `room_id` int UNSIGNED DEFAULT NULL,
  `target_name` varchar(100) NOT NULL,
  `reason` enum('spam','abuse','content','copyright','other') NOT NULL,
  `description` text NOT NULL,
  `duplicate_key` char(64) NOT NULL,
  `status` enum('new','pending','reviewed','rejected') NOT NULL DEFAULT 'new',
  `moderator_note` text,
  `reviewed_by` int UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `report_rate` (
  `actor_key` varchar(66) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `last_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `rooms` (
  `id` int UNSIGNED NOT NULL,
  `owner_id` int UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `cover` varchar(255) DEFAULT NULL,
  `video_url` text,
  `video_provider` enum('direct','youtube','vk','drive') NOT NULL DEFAULT 'direct',
  `video_position` decimal(12,3) UNSIGNED NOT NULL DEFAULT '0.000',
  `is_playing` tinyint(1) NOT NULL DEFAULT '0',
  `video_updated_at` datetime(3) DEFAULT NULL,
  `is_private` tinyint(1) NOT NULL DEFAULT '1',
  `requires_approval` tinyint(1) NOT NULL DEFAULT '1',
  `password_hash` varchar(255) DEFAULT NULL,
  `allow_guests` tinyint(1) NOT NULL DEFAULT '1',
  `max_participants` tinyint UNSIGNED NOT NULL DEFAULT '3',
  `premium_required` tinyint(1) NOT NULL DEFAULT '0',
  `is_banned` tinyint(1) NOT NULL DEFAULT '0',
  `ban_reason` varchar(2000) DEFAULT NULL,
  `invite_token` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `video_revision` int UNSIGNED NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `room_members` (
  `id` bigint UNSIGNED NOT NULL,
  `room_id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED DEFAULT NULL,
  `guest_token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `guest_name` varchar(50) DEFAULT NULL,
  `role` enum('member','moderator') NOT NULL DEFAULT 'member',
  `status` enum('pending','approved','banned') NOT NULL DEFAULT 'pending',
  `muted_until` datetime DEFAULT NULL,
  `banned_until` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `inspection_only` tinyint(1) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `room_socket_sessions` (
  `session_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` datetime NOT NULL,
  `user_id` int UNSIGNED DEFAULT NULL,
  `auth_version` int UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `room_tickets` (
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `member_id` bigint UNSIGNED NOT NULL,
  `session_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` datetime NOT NULL,
  `client_ip` varchar(45) DEFAULT NULL,
  `inspection` tinyint(1) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;



CREATE TABLE `users` (
  `id` int UNSIGNED NOT NULL,
  `login` varchar(50) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('user','admin','sysadmin') NOT NULL DEFAULT 'user',
  `avatar` varchar(255) DEFAULT NULL,
  `is_banned` tinyint(1) NOT NULL DEFAULT '0',
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0',
  `premium` tinyint(1) NOT NULL DEFAULT '0',
  `premium_date` datetime DEFAULT NULL,
  `last_login` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `public_profile` tinyint(1) NOT NULL DEFAULT '0',
  `public_profile_updated_at` datetime DEFAULT NULL,
  `email_verified_at` datetime DEFAULT NULL,
  `auth_version` int UNSIGNED NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


ALTER TABLE `admin_actions`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `email_outbox`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_outbox_flow` (`flow_hash`),
  ADD KEY `idx_outbox_created` (`created_at`);

ALTER TABLE `email_rate_limits`
  ADD PRIMARY KEY (`bucket`),
  ADD KEY `idx_rate_expiry` (`expires_at`);

ALTER TABLE `email_verifications`
  ADD PRIMARY KEY (`flow_hash`),
  ADD KEY `idx_verification_expiry` (`expires_at`),
  ADD KEY `idx_verification_user` (`user_id`);

ALTER TABLE `legal_acceptances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_legal_acceptance` (`actor_key`,`document_id`),
  ADD KEY `document_id` (`document_id`);

ALTER TABLE `legal_documents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_legal_version` (`document_type`,`content_hash`);

ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_room_history` (`room_id`,`id`),
  ADD KEY `idx_user_id` (`user_id`);

ALTER TABLE `reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_report_duplicate` (`duplicate_key`,`status`),
  ADD KEY `idx_report_date` (`created_at`);

ALTER TABLE `report_rate`
  ADD PRIMARY KEY (`actor_key`);

ALTER TABLE `rooms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_invite_token` (`invite_token`),
  ADD KEY `idx_owner_id` (`owner_id`),
  ADD KEY `idx_public_rooms` (`is_private`,`is_deleted`);

ALTER TABLE `room_members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_room_user` (`room_id`,`user_id`),
  ADD UNIQUE KEY `idx_room_guest` (`room_id`,`guest_token_hash`),
  ADD KEY `idx_member_user` (`user_id`),
  ADD KEY `idx_room_status` (`room_id`,`status`);

ALTER TABLE `room_socket_sessions`
  ADD PRIMARY KEY (`session_hash`),
  ADD KEY `idx_socket_session_expiry` (`expires_at`),
  ADD KEY `idx_socket_user` (`user_id`);

ALTER TABLE `room_tickets`
  ADD PRIMARY KEY (`token_hash`),
  ADD KEY `idx_ticket_expiry` (`expires_at`),
  ADD KEY `fk_ticket_session` (`session_hash`),
  ADD KEY `fk_ticket_member` (`member_id`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_login` (`login`),
  ADD UNIQUE KEY `idx_email` (`email`);


ALTER TABLE `admin_actions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `email_outbox`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `legal_acceptances`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `legal_documents`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `messages`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `reports`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `rooms`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `room_members`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `users`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;


ALTER TABLE `legal_acceptances`
  ADD CONSTRAINT `legal_acceptances_ibfk_1` FOREIGN KEY (`document_id`) REFERENCES `legal_documents` (`id`);

ALTER TABLE `messages`
  ADD CONSTRAINT `fk_messages_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_messages_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `rooms`
  ADD CONSTRAINT `fk_rooms_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `room_members`
  ADD CONSTRAINT `fk_members_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_members_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `room_tickets`
  ADD CONSTRAINT `fk_ticket_member` FOREIGN KEY (`member_id`) REFERENCES `room_members` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ticket_session` FOREIGN KEY (`session_hash`) REFERENCES `room_socket_sessions` (`session_hash`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
WATCHLOBBY_SCHEMA
fi
mysql "--defaults-file=$TMP/app.cnf" --binary-mode "$DB_NAME" < "$SCHEMA"
# После импорта приложению не нужны права изменения схемы.
"${ADMIN[@]}" -e "REVOKE CREATE, ALTER, INDEX, REFERENCES ON \`$DB_NAME\`.* FROM '$DB_USER'@'127.0.0.1';"
for table in admin_actions email_outbox email_rate_limits email_verifications legal_acceptances legal_documents messages reports report_rate rooms room_members room_socket_sessions room_tickets users; do
    [[ $("${ADMIN[@]}" -Nse "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME' AND table_name='$table' AND engine='InnoDB'") == 1 ]] || fail "Отсутствует таблица $table."
    [[ $("${ADMIN[@]}" -Nse "SELECT EXISTS(SELECT 1 FROM \`$DB_NAME\`.\`$table\` LIMIT 1)") == 0 ]] || fail "Таблица $table содержит данные; для новой установки нужен пустой дамп."
done
install -d -m 0750 -o root -g "$APP_GROUP" "$DEST/config"
# Значения ограничены безопасными символами; пароли генерируются автоматически.
cat > "$DEST/config/db.php" <<PHP
<?php
return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'dbname' => '$DB_NAME',
    'charset' => 'utf8mb4',
    'user' => '$DB_USER',
    'password' => '$DB_PASS',
];
PHP
unset DB_PASS
if (( WANT_SSL )); then ORIGIN="https://$DOMAIN"; else ORIGIN="http://$DOMAIN"; fi
cat > "$DEST/config/websocket.php" <<PHP
<?php
return [
    'listen' => 'websocket://127.0.0.1:$WS_PORT',
    'origins' => ['$ORIGIN'],
];
PHP
# Почтовая проверка включается лишь после успешной проверки SMTP и наличия обработчика.
printf '<?php\nreturn [\x27enabled\x27 => false];\n' > "$DEST/config/mail.php"
if [[ ! -f "$DEST/config/video.php" ]]; then
    cat > "$DEST/config/video.php" <<PHP
<?php
return [
    'youtube' => $YOUTUBE,
    'vk' => $VK,
    'drive' => false,
    'drive_browser_key' => '',
    'public_profiles' => false,
];
PHP
fi

STEP='права доступа и PHP-FPM'
info "$STEP"
# Только приложение пишет в runtime, загрузки и отдельную папку сессий.
# Исходный код, vendor и конфиги принадлежат root.
chown -R root:root "$DEST"
find "$DEST" -path "$DEST/config" -prune -o -path "$DEST/.git" -prune -o -type d -exec chmod 0755 {} +
find "$DEST" -path "$DEST/config" -prune -o -path "$DEST/.git" -prune -o -type f -exec chmod go-w,a+r {} +
chmod 0700 "$DEST/.git"
chown -R root:"$APP_GROUP" "$DEST/config"
find "$DEST/config" -type d -exec chmod 0750 {} +
find "$DEST/config" -type f -exec chmod 0640 {} +
install -d -m 0750 -o "$APP_USER" -g "$APP_GROUP" "$DEST/logs" "$DEST/logs/websocket" "$DEST/sessions"
chown -R "$APP_USER:$APP_GROUP" "$DEST/logs" "$DEST/sessions"
find "$DEST/logs" "$DEST/sessions" -type d -exec chmod 0750 {} +
find "$DEST/logs" "$DEST/sessions" -type f -exec chmod 0640 {} +
# www-data должен иметь возможность читать изображения, но не записывать их.
install -d -m 0755 -o "$APP_USER" -g "$APP_GROUP" "$DEST/public/uploads" "$DEST/public/uploads/avatars" "$DEST/public/uploads/room-covers"
install -d -m 0750 -o "$APP_USER" -g "$APP_GROUP" "$DEST/public/uploads/avatars/temp" "$DEST/public/uploads/room-covers/temp"
# ACL обеспечивает чтение новых файлов веб-сервером даже при umask 0027.
if ! command -v setfacl >/dev/null; then apt-get install -y --no-install-recommends acl; fi
setfacl -m u:www-data:rx "$DEST/public/uploads" "$DEST/public/uploads/avatars" "$DEST/public/uploads/room-covers" "$DEST/public/uploads/avatars/temp" "$DEST/public/uploads/room-covers/temp"
setfacl -m d:u:www-data:rx "$DEST/public/uploads/avatars" "$DEST/public/uploads/room-covers" "$DEST/public/uploads/avatars/temp" "$DEST/public/uploads/room-covers/temp"
cat > "$POOL" <<CONF
[$INSTANCE]
user = $APP_USER
group = $APP_GROUP
listen = $FPM_SOCKET
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = ondemand
pm.max_children = 8
pm.process_idle_timeout = 15s
pm.max_requests = 500
request_terminate_timeout = 60s
clear_env = yes
security.limit_extensions = .php
php_admin_flag[display_errors] = off
php_admin_flag[log_errors] = on
php_admin_flag[expose_php] = off
php_admin_value[error_log] = $DEST/logs/php-error.log
php_admin_value[session.save_path] = $DEST/sessions
php_admin_value[session.use_strict_mode] = 1
php_admin_value[session.gc_probability] = 1
php_admin_value[session.gc_divisor] = 100
php_admin_value[session.use_only_cookies] = 1
php_admin_value[session.cookie_httponly] = 1
php_admin_value[upload_max_filesize] = 10M
php_admin_value[post_max_size] = 12M
php_admin_value[memory_limit] = 256M
php_admin_value[max_execution_time] = 30
php_admin_value[zend.exception_ignore_args] = 1
CONF
chmod 0644 "$POOL"
/usr/sbin/php-fpm8.3 -t
systemctl reload php8.3-fpm
runuser -u "$APP_USER" -- "$PHP" -r 'require $argv[1]."/vendor/autoload.php"; echo App\Core\Database::executeQuery("SELECT 1")->fetchColumn(), PHP_EOL;' "$DEST"

STEP='служба WebSocket'
info "$STEP"
cat > "/etc/systemd/system/$WS_UNIT" <<UNIT
[Unit]
Description=WatchLobby WebSocket ($INSTANCE)
After=network.target mysql.service
Requires=mysql.service

[Service]
Type=simple
User=$APP_USER
Group=$APP_GROUP
WorkingDirectory=$DEST
ExecStart=$PHP $DEST/websocket/server.php start
Restart=on-failure
RestartSec=3
TimeoutStopSec=20
KillMode=mixed
KillSignal=SIGINT
UMask=0027
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=full
ProtectHome=true

[Install]
WantedBy=multi-user.target
UNIT
chmod 0644 "/etc/systemd/system/$WS_UNIT"
systemctl daemon-reload
systemctl enable --now "$WS_UNIT"
for ((i=0;i<20;i++)); do
    if systemctl is-active --quiet "$WS_UNIT" && [[ -n $(ss -H -ltn "sport = :$WS_PORT" | grep -F "127.0.0.1:$WS_PORT" || true) ]]; then break; fi
    sleep 1
done
systemctl is-active --quiet "$WS_UNIT" || fail 'WebSocket не запустился.'
[[ -n $(ss -H -ltn "sport = :$WS_PORT" | grep -F "127.0.0.1:$WS_PORT" || true) ]] || fail 'WebSocket не слушает локальный порт.'

STEP='конфигурация веб-сервера'
info "$STEP"
WEB_CONF="$CANDIDATE_CONF"
WEB_LINK="$CANDIDATE_LINK"
ACME_DIR="/var/www/$INSTANCE-acme"
[[ ! -e "$ACME_DIR" && ! -L "$ACME_DIR" ]] || fail 'Каталог ACME уже существует.'
install -d -m 0755 -o root -g root "$ACME_DIR/.well-known/acme-challenge"
# Генерация отдельного vhost. Для HTTPS используется отдельный HTTP-блок с редиректом.
write_apache(){
    local tls=$1 port=80
    (( tls == 0 )) || port=443
    {
        if (( tls )); then
            cat <<CONF
<VirtualHost *:80>
    ServerName $DOMAIN
    DocumentRoot "$ACME_DIR"
    Alias /.well-known/acme-challenge/ "$ACME_DIR/.well-known/acme-challenge/"
    <Directory "$ACME_DIR">
        Require all granted
        AllowOverride None
        Options -Indexes
    </Directory>
    RewriteEngine On
    RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/
    RewriteRule ^ https://$DOMAIN%{REQUEST_URI} [R=301,L,NE]
</VirtualHost>
CONF
        fi
        cat <<CONF
<VirtualHost *:$port>
    ServerName $DOMAIN
    DocumentRoot "$DEST/public"
    DirectoryIndex index.php
    <Directory "$DEST/public">
        Options +FollowSymLinks -Indexes -MultiViews -ExecCGI -Includes
        AllowOverride None
        Require all granted
        RewriteEngine On
        RewriteRule "(^|/)\.(?!well-known/)" - [F,END]
        RewriteRule "\.(?:bak|old|orig|sql|zip|log|ini|phar|phtml|swp)$" - [F,NC,END]
        RewriteRule "^uploads/(?!((avatars|room-covers)/(temp/)?[a-f0-9]{32}\.(png|webp))$)" - [F,END]
        RewriteRule "^(?!index\.php$).*\.php(?:/|$)" - [F,NC,END]
        RewriteCond %{REQUEST_FILENAME} !-f
        RewriteCond %{REQUEST_FILENAME} !-d
        RewriteRule ^ index.php [QSA,END]
        <FilesMatch "\.(?i:php|pht|phtml|phar|php[0-9]+)$">
            Require all denied
        </FilesMatch>
        <Files "index.php">
            Require all granted
            SetHandler "proxy:unix:$FPM_SOCKET|fcgi://localhost/"
        </Files>
    </Directory>
    <Directory "$DEST/public/uploads">
        AllowOverride None
        Options -Indexes -ExecCGI -Includes
        <FilesMatch "\.(?i:php|pht|phtml|phar|php[0-9]+)$">
            Require all denied
        </FilesMatch>
    </Directory>
    Alias /.well-known/acme-challenge/ "$ACME_DIR/.well-known/acme-challenge/"
    <Directory "$ACME_DIR">
        Require all granted
        AllowOverride None
        Options -Indexes
    </Directory>
    ProxyRequests Off
    ProxyPreserveHost On
    ProxyPass /ws/ ws://127.0.0.1:$WS_PORT/ retry=0 timeout=3600
    ProxyPassReverse /ws/ ws://127.0.0.1:$WS_PORT/
    Header always set X-Content-Type-Options "nosniff"
    LimitRequestBody 12582912
    ErrorLog \${APACHE_LOG_DIR}/$INSTANCE-error.log
    CustomLog \${APACHE_LOG_DIR}/$INSTANCE-access.log combined
CONF
        if (( tls )); then
            cat <<CONF
    SSLEngine on
    SSLCertificateFile /etc/letsencrypt/live/$DOMAIN/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/$DOMAIN/privkey.pem
    SSLProtocol -all +TLSv1.2 +TLSv1.3
CONF
        fi
        echo '</VirtualHost>'
    } > "$WEB_CONF"
}
write_nginx(){
    local tls=$1
    {
        if (( tls )); then
            cat <<CONF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    location ^~ /.well-known/acme-challenge/ { root $ACME_DIR; try_files \$uri =404; }
    location / { return 301 https://$DOMAIN\$request_uri; }
}
CONF
        fi
        echo 'server {'
        if (( tls )); then
            cat <<CONF
    listen 443 ssl;
    listen [::]:443 ssl;
    ssl_certificate /etc/letsencrypt/live/$DOMAIN/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/$DOMAIN/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
CONF
        else
            printf '    listen 80;\n    listen [::]:80;\n'
        fi
        cat <<CONF
    server_name $DOMAIN;
    root $DEST/public;
    index index.php;
    autoindex off;
    client_max_body_size 12m;
    access_log /var/log/nginx/$INSTANCE-access.log;
    error_log /var/log/nginx/$INSTANCE-error.log;
    add_header X-Content-Type-Options nosniff always;
    location ^~ /.well-known/acme-challenge/ { root $ACME_DIR; try_files \$uri =404; }
    location = /ws/ {
        proxy_pass http://127.0.0.1:$WS_PORT/;
        proxy_http_version 1.1;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_read_timeout 3600s;
        proxy_send_timeout 3600s;
        proxy_buffering off;
    }
    location ^~ /uploads/ {
        location ~ "^/uploads/(avatars|room-covers)/(temp/)?[a-f0-9]{32}\\.(png|webp)\$" { try_files \$uri =404; }
        location ~ . { return 403; }
    }
    location ~ (^|/)\. { return 403; }
    location ~* \.(bak|old|orig|sql|zip|log|ini|phar|phtml|swp)\$ { return 403; }
    location = /index.php {
        include /etc/nginx/fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $DEST/public/index.php;
        fastcgi_pass unix:$FPM_SOCKET;
    }
    location ~* \.(php[0-9]*|pht|phtml|phar)(?:/|\$) { return 403; }
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
}
CONF
    } > "$WEB_CONF"
}
write_acme_only(){
    if [[ "$WEB" == apache2 ]]; then
        cat > "$WEB_CONF" <<CONF
<VirtualHost *:80>
    ServerName $DOMAIN
    DocumentRoot "$ACME_DIR"
    <Directory "$ACME_DIR">
        AllowOverride None
        Options -Indexes
        Require all granted
    </Directory>
    RewriteEngine On
    RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/
    RewriteRule ^ - [R=503,L]
</VirtualHost>
CONF
    else
        cat > "$WEB_CONF" <<CONF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    location ^~ /.well-known/acme-challenge/ { root $ACME_DIR; try_files \$uri =404; }
    location / { return 503; }
}
CONF
    fi
}
web_test(){ if [[ "$WEB" == apache2 ]]; then apache2ctl configtest; else nginx -t; fi; }
web_reload(){ systemctl enable "$WEB"; if systemctl is-active --quiet "$WEB"; then systemctl reload "$WEB"; else systemctl start "$WEB"; fi; }
if [[ "$WEB" == apache2 ]]; then
    a2enmod rewrite proxy proxy_fcgi proxy_http proxy_wstunnel headers >/dev/null
    if (( WANT_SSL )); then a2enmod ssl >/dev/null; fi
    write_apache 0
else
    write_nginx 0
fi
if (( WANT_SSL )); then write_acme_only; fi
chmod 0644 "$WEB_CONF"
ln -s "$WEB_CONF" "$WEB_LINK"
web_test
web_reload
WEB_ACTIVE=1

STEP='HTTPS'
if (( WANT_SSL )); then
    info 'Получение сертификата. DNS должен указывать на этот сервер; порт 80 должен быть доступен извне.'
    if ! certbot certonly --webroot -w "$ACME_DIR" -d "$DOMAIN" --cert-name "$DOMAIN" --agree-tos --non-interactive --email "$ACME_EMAIL" --keep-until-expiring; then
        # Не оставляем публичный HTTP-вход после неудачи обязательного HTTPS.
        rm -f -- "$WEB_LINK"
        web_test && web_reload
        WEB_ACTIVE=0
        WEB_CONF=''; WEB_LINK=''
        fail 'Сертификат не получен. Vhost отключён; БД и проект сохранены. Проверьте DNS и доступность порта 80.'
    fi
    cp -- "$WEB_CONF" "$TMP/http.conf"
    if [[ "$WEB" == apache2 ]]; then write_apache 1; else write_nginx 1; fi
    chmod 0644 "$WEB_CONF"
    if ! web_test || ! web_reload; then
        cp -- "$TMP/http.conf" "$WEB_CONF"
        rm -f -- "$WEB_LINK"
        web_test && web_reload
        WEB_ACTIVE=0
        WEB_CONF=''; WEB_LINK=''
        fail 'Не удалось активировать HTTPS. Виртуальный хост отключён.'
    fi
    # Certbot certonly не устанавливает плагин перезагрузки веб-сервера автоматически.
    install -d -m 0755 /etc/letsencrypt/renewal-hooks/deploy
    HOOK="/etc/letsencrypt/renewal-hooks/deploy/$INSTANCE-reload.sh"
    [[ ! -e "$HOOK" ]] || fail "Уже существует $HOOK"
    printf '#!/bin/sh\n/bin/systemctl reload %s\n' "$WEB" > "$HOOK"
    chmod 0755 "$HOOK"
    systemctl enable --now certbot.timer
fi

STEP='почтовый модуль'
if (( WANT_MAIL )); then
    info 'Настройка SMTP (почтовый сервер должен уже существовать).'
    if [[ ! -f "$DEST/tools/mail-worker.php" ]]; then
        warn 'В репозитории нет tools/mail-worker.php. Почтовый модуль остаётся отключённым.'
        WANT_MAIL=0
    else
        SMTP_HOST=$(ask 'SMTP host' '127.0.0.1')
        SMTP_PORT=$(ask 'SMTP port' '587')
        SMTP_ENC=$(ask 'Шифрование (tls/ssl/none; none только loopback)' 'tls')
        SMTP_USER=$(ask 'SMTP login (пусто, если без авторизации)' '')
        SMTP_PASS=$(secret 'SMTP пароль (пусто, если без авторизации)')
        SMTP_FROM=$(ask 'Email отправителя' "noreply@$DOMAIN")
        [[ "$SMTP_HOST" =~ ^[a-zA-Z0-9.:-]+$ && "$SMTP_PORT" =~ ^[1-9][0-9]{0,4}$ ]] && (( SMTP_PORT <= 65535 )) || fail 'Некорректный SMTP адрес или порт.'
        case "$SMTP_ENC" in tls|ssl) ;; none) [[ "$SMTP_HOST" == 127.0.0.1 || "$SMTP_HOST" == ::1 ]] || fail 'SMTP без TLS разрешён только на loopback.'; SMTP_ENC='' ;; *) fail 'Некорректный режим SMTP.' ;; esac
        # var_export безопасно сериализует произвольные строки PHP (включая кавычки в паролях).
        SMTP_HOST="$SMTP_HOST" SMTP_PORT="$SMTP_PORT" SMTP_ENC="$SMTP_ENC" SMTP_USER="$SMTP_USER" SMTP_PASS="$SMTP_PASS" SMTP_FROM="$SMTP_FROM" MAIL_KEY="$MAIL_KEY" "$PHP" -r '
            $c=["enabled"=>true,"host"=>getenv("SMTP_HOST"),"port"=>(int)getenv("SMTP_PORT"),"encryption"=>getenv("SMTP_ENC"),"username"=>getenv("SMTP_USER"),"password"=>getenv("SMTP_PASS"),"from_email"=>getenv("SMTP_FROM"),"from_name"=>"WatchLobby","secret"=>getenv("MAIL_KEY")];
            if (!filter_var($c["from_email"], FILTER_VALIDATE_EMAIL)) exit(1);
            echo "<?php\nreturn ".var_export($c,true).";\n";
        ' > "$TMP/mail.php"
        unset SMTP_PASS
        # Проверяем SMTP-аутентификацию, не отправляя письма.
        install -m 0640 -o root -g "$APP_GROUP" "$TMP/mail.php" "$DEST/config/mail-candidate.php"
        if runuser -u "$APP_USER" -- "$PHP" -r '
            require $argv[1]."/vendor/autoload.php";
            $c=require $argv[1]."/config/mail-candidate.php";
            try {$m=new PHPMailer\PHPMailer\PHPMailer(true); $m->isSMTP(); $m->Host=$c["host"]; $m->Port=$c["port"]; $m->SMTPAuth=$c["username"]!==""; $m->Username=$c["username"]; $m->Password=$c["password"]; $m->SMTPSecure=$c["encryption"]; $m->SMTPAutoTLS=$c["encryption"]!==""; $m->Timeout=8; if(!$m->smtpConnect()) exit(1); $m->smtpClose();} catch(Throwable $e){exit(1);}
        ' "$DEST"; then
            install -m 0640 -o root -g "$APP_GROUP" "$DEST/config/mail-candidate.php" "$DEST/config/mail.php"
            cat > "/etc/systemd/system/$MAIL_UNIT" <<UNIT
[Unit]
Description=WatchLobby mail queue ($INSTANCE)
After=network-online.target mysql.service
Requires=mysql.service
[Service]
Type=oneshot
User=$APP_USER
Group=$APP_GROUP
WorkingDirectory=$DEST
ExecStart=$PHP $DEST/tools/mail-worker.php
TimeoutStartSec=90
UMask=0027
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=full
ProtectHome=true
UNIT
            cat > "/etc/systemd/system/$MAIL_TIMER" <<UNIT
[Unit]
Description=WatchLobby mail queue timer ($INSTANCE)
[Timer]
OnBootSec=30s
OnUnitActiveSec=60s
AccuracySec=5s
Unit=$MAIL_UNIT
[Install]
WantedBy=timers.target
UNIT
            chmod 0644 "/etc/systemd/system/$MAIL_UNIT" "/etc/systemd/system/$MAIL_TIMER"
            systemctl daemon-reload
            if ! systemctl start "$MAIL_UNIT" || ! systemctl enable --now "$MAIL_TIMER"; then
                printf '<?php\nreturn [\x27enabled\x27 => false];\n' > "$DEST/config/mail.php"
                systemctl disable --now "$MAIL_TIMER" 2>/dev/null || true
                WANT_MAIL=0
                warn 'Обработчик почты не запустился. Подтверждение email отключено.'
            else
                warn 'SMTP-подключение успешно, но доставляемость писем необходимо проверить регистрацией.'
            fi
        else
            WANT_MAIL=0
            warn 'SMTP не прошёл проверку. Регистрация будет работать без подтверждения email.'
        fi
        rm -f -- "$DEST/config/mail-candidate.php"
        systemctl restart "$WS_UNIT"
    fi
fi
unset MAIL_KEY

STEP='очистка технических данных'
if [[ -f "$DEST/tools/cleanup.php" ]]; then
    info 'Настройка периодической очистки просроченных записей и временных изображений.'
    cat > "/etc/systemd/system/$CLEAN_UNIT" <<UNIT
[Unit]
Description=WatchLobby technical cleanup ($INSTANCE)
After=mysql.service
Requires=mysql.service
[Service]
Type=oneshot
User=$APP_USER
Group=$APP_GROUP
WorkingDirectory=$DEST
ExecStart=$PHP $DEST/tools/cleanup.php
TimeoutStartSec=120
UMask=0027
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=full
ProtectHome=true
UNIT
    cat > "/etc/systemd/system/$CLEAN_TIMER" <<UNIT
[Unit]
Description=WatchLobby technical cleanup timer ($INSTANCE)
[Timer]
OnBootSec=10min
OnUnitActiveSec=1h
Unit=$CLEAN_UNIT
[Install]
WantedBy=timers.target
UNIT
    chmod 0644 "/etc/systemd/system/$CLEAN_UNIT" "/etc/systemd/system/$CLEAN_TIMER"
    systemctl daemon-reload
    systemctl start "$CLEAN_UNIT"
    systemctl enable --now "$CLEAN_TIMER"
else
    warn 'В репозитории нет tools/cleanup.php. Настройте очистку технических записей и временных загрузок отдельно.'
fi
# Сроки хранения журналов и пользовательского контента определяет владелец сервиса.
STEP='финальная диагностика'
info "$STEP"
web_test
for service in mysql php8.3-fpm "$WEB" "$WS_UNIT"; do
    systemctl is-active --quiet "$service" || fail "Служба $service не активна."
    printf '[OK] %s\n' "$service"
done
if (( WANT_SSL )); then
    CURL_BASE=(curl --noproxy '*' --silent --show-error --max-time 15 --resolve "$DOMAIN:443:127.0.0.1")
else
    CURL_BASE=(curl --noproxy '*' --silent --show-error --max-time 15 --resolve "$DOMAIN:80:127.0.0.1")
fi
for route in / /login /register /privacy /tos; do
    code=$("${CURL_BASE[@]}" -o /dev/null -w '%{http_code}' "$ORIGIN$route")
    [[ "$code" == 200 ]] || fail "Маршрут $route вернул HTTP $code. Проверьте журналы."
    printf '[OK] HTTP %s %s\n' "$code" "$route"
done
for route in '/.git/config' '/config/db.php' '/uploads/avatars/test.php' '/test.sql' '/test.php5'; do
    code=$("${CURL_BASE[@]}" -o /dev/null -w '%{http_code}' "$ORIGIN$route")
    [[ "$code" == 403 || "$code" == 404 ]] || fail "Защищённый путь $route вернул HTTP $code."
done
# Проверяем HTTP Upgrade через прокси; таймаут ожидаем, если соединение остаётся открытым.
"${CURL_BASE[@]}" --max-time 3 --http1.1 -D "$TMP/ws-headers" -o /dev/null \
    -H 'Connection: Upgrade' -H 'Upgrade: websocket' -H 'Sec-WebSocket-Version: 13' \
    -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' -H "Origin: $ORIGIN" "$ORIGIN/ws/" 2>/dev/null || true
if grep -qiE '^HTTP/1\.[01] 101' "$TMP/ws-headers"; then
    printf '[OK] WebSocket Upgrade\n'
else
    fail 'Прокси WebSocket не вернул HTTP 101. Проверьте журнал службы и конфигурацию.'
fi
if command -v ufw >/dev/null && ufw status | grep -q '^Status: active'; then
    warn 'UFW активен. Проверьте доступность 80/tcp и 443/tcp снаружи. Порт WebSocket и MySQL открывать не нужно.'
fi
SUCCESS=1
printf '\n=======================================\n  WatchLobby установлен\n=======================================\n'
printf 'Сайт: %s\nКаталог: %s\nGit commit: %s\nБаза: %s\nMySQL user: %s\nWebSocket: %s\nPHP-FPM: %s\nПочта: %s\n' "$ORIGIN" "$DEST" "$COMMIT" "$DB_NAME" "$DB_USER" "$WS_UNIT" "$POOL" "$([[ "$WANT_MAIL" == 1 ]] && echo 'включена' || echo 'отключена')"
printf '\nПароль базы хранится только в %s/config/db.php.\n' "$DEST"
printf 'Журнал установки: %s\n' "$LOG"
printf 'Логи: journalctl -u %s -n 100; %s/logs/\n' "$WS_UNIT" "$DEST"
printf 'Зарегистрируйте свой аккаунт и выдайте ему sysadmin через MySQL.\n'
printf 'Перед публичным запуском проверьте домен, реквизиты и контактные данные в юридических документах, SEO и шаблонах писем.\n'
printf 'Проверьте создание комнаты, чат, синхронизацию, загрузки и почту в браузере.\n'
