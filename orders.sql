-- --------------------------------------------------------
-- Migração: módulo de Ordens de Serviço
-- Rode este arquivo no banco `warehouse` (phpMyAdmin > Importar)
-- depois de já ter importado o warehouse.sql.
-- --------------------------------------------------------

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client` int(11) NOT NULL,
  `product` int(11) NOT NULL,
  `imei` varchar(20) NOT NULL DEFAULT '',
  `device_password` varchar(30) NOT NULL DEFAULT '',
  `defect` text NOT NULL,
  `service` text NOT NULL,
  `price` double NOT NULL DEFAULT 0,
  `notes` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'aberta',
  `user_created` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `finished_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_order_client` (`client`),
  KEY `fk_order_user` (`user_created`),
  CONSTRAINT `fk_order_client` FOREIGN KEY (`client`) REFERENCES `clients` (`id`),
  CONSTRAINT `fk_order_user` FOREIGN KEY (`user_created`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `order_parts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `description` varchar(255) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `cost` double NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_part_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `whatsapp_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT '',
  `phone` varchar(20) NOT NULL DEFAULT '',
  `message` text NOT NULL,
  `ok` tinyint(1) NOT NULL DEFAULT 0,
  `error` varchar(255) NOT NULL DEFAULT '',
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
