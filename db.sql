-- База данных: example (облачное хранилище)
CREATE DATABASE IF NOT EXISTS `example` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `example`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Таблица пользователей
-- ----------------------------
DROP TABLE IF EXISTS `file_share`;
DROP TABLE IF EXISTS `file`;
DROP TABLE IF EXISTS `directory`;
DROP TABLE IF EXISTS `user`;

CREATE TABLE `user` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('user','admin') NOT NULL DEFAULT 'user',
  `age` tinyint(3) unsigned DEFAULT NULL COMMENT 'возраст',
  `gender` varchar(20) DEFAULT NULL COMMENT 'пол: male, female, other',
  `reset_token` varchar(64) DEFAULT NULL,
  `reset_token_expires` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------
-- Таблица каталогов
-- ----------------------------
CREATE TABLE `directory` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `parent_id` int(11) unsigned DEFAULT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `parent_id` (`parent_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `directory_user_fk` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE,
  CONSTRAINT `directory_parent_fk` FOREIGN KEY (`parent_id`) REFERENCES `directory` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------
-- Таблица файлов
-- ----------------------------
CREATE TABLE `file` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `directory_id` int(11) unsigned DEFAULT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `storage_path` varchar(512) DEFAULT NULL COMMENT 'путь к файлу на диске или идентификатор',
  `size` bigint(20) unsigned DEFAULT 0,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `directory_id` (`directory_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `file_directory_fk` FOREIGN KEY (`directory_id`) REFERENCES `directory` (`id`) ON DELETE SET NULL,
  CONSTRAINT `file_user_fk` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------
-- Таблица общего доступа к файлам
-- ----------------------------
CREATE TABLE `file_share` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `file_id` int(11) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `permission` enum('read','write') NOT NULL DEFAULT 'read',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `file_user` (`file_id`,`user_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `file_share_file_fk` FOREIGN KEY (`file_id`) REFERENCES `file` (`id`) ON DELETE CASCADE,
  CONSTRAINT `file_share_user_fk` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------
-- Тестовые данные
-- ----------------------------
-- Пароль для всех тестовых пользователей: 12345678
INSERT INTO `user` (`email`, `password_hash`, `role`, `age`, `gender`) VALUES
('admin@example.com', '$2y$10$j.lAmXhHIgLGXKIJ6UedGeLHWHxRKRsZirkPvsQokaWfpmqx0skxi', 'admin', 30, 'male'),
('user1@example.com', '$2y$10$j.lAmXhHIgLGXKIJ6UedGeLHWHxRKRsZirkPvsQokaWfpmqx0skxi', 'user', 25, 'female'),
('user2@example.com', '$2y$10$j.lAmXhHIgLGXKIJ6UedGeLHWHxRKRsZirkPvsQokaWfpmqx0skxi', 'user', 28, 'male');

INSERT INTO `directory` (`name`, `parent_id`, `user_id`) VALUES
('Документы', NULL, 1),
('Фото', NULL, 1),
('Рабочие', 1, 1);

INSERT INTO `file` (`name`, `directory_id`, `user_id`, `storage_path`, `size`) VALUES
('readme.txt', 1, 1, 'uploads/1/readme.txt', 1024),
('report.pdf', 1, 1, 'uploads/1/report.pdf', 51200),
('image.png', 2, 1, 'uploads/1/image.png', 204800);

INSERT INTO `file_share` (`file_id`, `user_id`, `permission`) VALUES
(1, 2, 'read'),
(2, 2, 'write');

-- Если таблица user уже существовала без полей age, gender — выполните по очереди:
-- ALTER TABLE `user` ADD COLUMN `age` tinyint(3) unsigned DEFAULT NULL COMMENT 'возраст' AFTER `role`;
-- ALTER TABLE `user` ADD COLUMN `gender` varchar(20) DEFAULT NULL COMMENT 'пол' AFTER `age`;
