-- phpMyAdmin SQL Dump
-- version 5.2.1deb3
-- https://www.phpmyadmin.net/
--
-- Хост: localhost:3306
-- Время создания: Дек 13 2026 г., 16:25
-- Версия сервера: 8.0.46-0ubuntu0.24.04.6
-- Версия PHP: 8.3.6

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База данных: `WatchLobby`
--

-- --------------------------------------------------------

--
-- Структура таблицы `admin_actions`
--

CREATE TABLE `admin_actions` (
  `id` bigint UNSIGNED NOT NULL,
  `admin_id` int UNSIGNED NOT NULL,
  `action` varchar(60) NOT NULL,
  `target_type` varchar(20) NOT NULL,
  `target_id` bigint UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `email_outbox`
--

CREATE TABLE `email_outbox` (
  `id` bigint UNSIGNED NOT NULL,
  `flow_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payload` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `email_rate_limits`
--

CREATE TABLE `email_rate_limits` (
  `bucket` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `hits` int UNSIGNED NOT NULL,
  `expires_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `email_verifications`
--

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

-- --------------------------------------------------------

--
-- Структура таблицы `legal_acceptances`
--

CREATE TABLE `legal_acceptances` (
  `id` bigint UNSIGNED NOT NULL,
  `actor_key` varchar(66) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `document_id` bigint UNSIGNED NOT NULL,
  `accepted_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `acceptance_type` enum('accepted','acknowledged') NOT NULL DEFAULT 'accepted',
  `age_confirmed` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `legal_documents`
--

CREATE TABLE `legal_documents` (
  `id` bigint UNSIGNED NOT NULL,
  `document_type` varchar(30) NOT NULL,
  `content_hash` char(64) NOT NULL,
  `content` mediumtext NOT NULL,
  `effective_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `messages`
--

CREATE TABLE `messages` (
  `id` bigint UNSIGNED NOT NULL,
  `room_id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED DEFAULT NULL,
  `guest_token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `guest_name` varchar(50) DEFAULT NULL,
  `text` text NOT NULL,
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ;

-- --------------------------------------------------------

--
-- Структура таблицы `reports`
--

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
) ;

-- --------------------------------------------------------

--
-- Структура таблицы `report_rate`
--

CREATE TABLE `report_rate` (
  `actor_key` varchar(66) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `last_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `rooms`
--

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
) ;

-- --------------------------------------------------------

--
-- Структура таблицы `room_members`
--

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
) ;

-- --------------------------------------------------------

--
-- Структура таблицы `room_socket_sessions`
--

CREATE TABLE `room_socket_sessions` (
  `session_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` datetime NOT NULL,
  `user_id` int UNSIGNED DEFAULT NULL,
  `auth_version` int UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `room_tickets`
--

CREATE TABLE `room_tickets` (
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `member_id` bigint UNSIGNED NOT NULL,
  `session_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` datetime NOT NULL,
  `client_ip` varchar(45) DEFAULT NULL,
  `inspection` tinyint(1) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `users`
--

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

--
-- Индексы сохранённых таблиц
--

--
-- Индексы таблицы `admin_actions`
--
ALTER TABLE `admin_actions`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `email_outbox`
--
ALTER TABLE `email_outbox`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_outbox_flow` (`flow_hash`),
  ADD KEY `idx_outbox_created` (`created_at`);

--
-- Индексы таблицы `email_rate_limits`
--
ALTER TABLE `email_rate_limits`
  ADD PRIMARY KEY (`bucket`),
  ADD KEY `idx_rate_expiry` (`expires_at`);

--
-- Индексы таблицы `email_verifications`
--
ALTER TABLE `email_verifications`
  ADD PRIMARY KEY (`flow_hash`),
  ADD KEY `idx_verification_expiry` (`expires_at`),
  ADD KEY `idx_verification_user` (`user_id`);

--
-- Индексы таблицы `legal_acceptances`
--
ALTER TABLE `legal_acceptances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_legal_acceptance` (`actor_key`,`document_id`),
  ADD KEY `document_id` (`document_id`);

--
-- Индексы таблицы `legal_documents`
--
ALTER TABLE `legal_documents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_legal_version` (`document_type`,`content_hash`);

--
-- Индексы таблицы `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_room_history` (`room_id`,`id`),
  ADD KEY `idx_user_id` (`user_id`);

--
-- Индексы таблицы `reports`
--
ALTER TABLE `reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_report_duplicate` (`duplicate_key`,`status`),
  ADD KEY `idx_report_date` (`created_at`);

--
-- Индексы таблицы `report_rate`
--
ALTER TABLE `report_rate`
  ADD PRIMARY KEY (`actor_key`);

--
-- Индексы таблицы `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_invite_token` (`invite_token`),
  ADD KEY `idx_owner_id` (`owner_id`),
  ADD KEY `idx_public_rooms` (`is_private`,`is_deleted`);

--
-- Индексы таблицы `room_members`
--
ALTER TABLE `room_members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_room_user` (`room_id`,`user_id`),
  ADD UNIQUE KEY `idx_room_guest` (`room_id`,`guest_token_hash`),
  ADD KEY `idx_member_user` (`user_id`),
  ADD KEY `idx_room_status` (`room_id`,`status`);

--
-- Индексы таблицы `room_socket_sessions`
--
ALTER TABLE `room_socket_sessions`
  ADD PRIMARY KEY (`session_hash`),
  ADD KEY `idx_socket_session_expiry` (`expires_at`),
  ADD KEY `idx_socket_user` (`user_id`);

--
-- Индексы таблицы `room_tickets`
--
ALTER TABLE `room_tickets`
  ADD PRIMARY KEY (`token_hash`),
  ADD KEY `idx_ticket_expiry` (`expires_at`),
  ADD KEY `fk_ticket_session` (`session_hash`),
  ADD KEY `fk_ticket_member` (`member_id`);

--
-- Индексы таблицы `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_login` (`login`),
  ADD UNIQUE KEY `idx_email` (`email`);

--
-- AUTO_INCREMENT для сохранённых таблиц
--

--
-- AUTO_INCREMENT для таблицы `admin_actions`
--
ALTER TABLE `admin_actions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `email_outbox`
--
ALTER TABLE `email_outbox`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `legal_acceptances`
--
ALTER TABLE `legal_acceptances`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `legal_documents`
--
ALTER TABLE `legal_documents`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `messages`
--
ALTER TABLE `messages`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `reports`
--
ALTER TABLE `reports`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `rooms`
--
ALTER TABLE `rooms`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `room_members`
--
ALTER TABLE `room_members`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `users`
--
ALTER TABLE `users`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Ограничения внешнего ключа сохраненных таблиц
--

--
-- Ограничения внешнего ключа таблицы `legal_acceptances`
--
ALTER TABLE `legal_acceptances`
  ADD CONSTRAINT `legal_acceptances_ibfk_1` FOREIGN KEY (`document_id`) REFERENCES `legal_documents` (`id`);

--
-- Ограничения внешнего ключа таблицы `messages`
--
ALTER TABLE `messages`
  ADD CONSTRAINT `fk_messages_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_messages_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

--
-- Ограничения внешнего ключа таблицы `rooms`
--
ALTER TABLE `rooms`
  ADD CONSTRAINT `fk_rooms_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

--
-- Ограничения внешнего ключа таблицы `room_members`
--
ALTER TABLE `room_members`
  ADD CONSTRAINT `fk_members_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_members_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

--
-- Ограничения внешнего ключа таблицы `room_tickets`
--
ALTER TABLE `room_tickets`
  ADD CONSTRAINT `fk_ticket_member` FOREIGN KEY (`member_id`) REFERENCES `room_members` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ticket_session` FOREIGN KEY (`session_hash`) REFERENCES `room_socket_sessions` (`session_hash`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
