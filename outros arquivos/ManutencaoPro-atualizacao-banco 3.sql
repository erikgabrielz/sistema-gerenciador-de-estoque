-- =====================================================================
-- ManutençãoPro - atualização do banco de dados para PRODUÇÃO
-- Gerado em 10/12/2026
--
-- O que este arquivo faz:
--   1. Cria TODAS as tabelas que faltarem (inclusive clientes e O.S, se o
--      banco for de uma versão bem antiga)
--   2. Adiciona as colunas e índices novos nas tabelas que já existiam
--   3. Ajusta os dados antigos (técnico das O.S, garantia, matriz, etc.)
--
-- É SEGURO rodar mais de uma vez: tudo usa IF NOT EXISTS e os ajustes
-- de dados só mexem no que ainda está vazio.
--
-- Requer MariaDB 10.3 ou mais novo (o mesmo do XAMPP e da maioria das
-- hospedagens cPanel). Antes de rodar: FAÇA UM BACKUP do banco.
--
-- Como rodar: phpMyAdmin > selecione o banco > aba SQL (ou Importar)
-- > escolha este arquivo > Executar.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '-03:00';
SET FOREIGN_KEY_CHECKS = 0;


-- ---------------------------------------------------------------------
-- 1. TABELAS (cria as que não existem)
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `user` varchar(30) NOT NULL,
  `password` varchar(100) NOT NULL,
  `level` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  `modified` timestamp NOT NULL DEFAULT current_timestamp(),
  `store_id` int(11) DEFAULT NULL,
  `role` varchar(10) NOT NULL DEFAULT 'dono',
  `terms_accepted_at` datetime DEFAULT NULL,
  `terms_version` varchar(20) NOT NULL DEFAULT '',
  `signature` mediumtext DEFAULT NULL,
  `signature_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user` (`user`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_users_store` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `brands` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `brand` varchar(30) NOT NULL,
  `owner` int(11) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_owner` (`owner`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category` varchar(30) NOT NULL,
  `owner` int(11) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_owner` (`owner`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `extras` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `extra` text NOT NULL,
  `owner` int(11) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_owner` (`owner`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product` varchar(50) NOT NULL,
  `owner` int(11) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_owner` (`owner`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `suppliers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier` varchar(50) NOT NULL,
  `owner` int(11) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_owner` (`owner`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(30) NOT NULL,
  `owner` int(11) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_owner` (`owner`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `clients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `cpf` varchar(18) NOT NULL,
  `email` varchar(150) NOT NULL DEFAULT 'Não consta',
  `phone` varchar(15) NOT NULL,
  `cep` varchar(12) NOT NULL DEFAULT 'Não consta',
  `street` varchar(50) NOT NULL DEFAULT 'Não consta',
  `number` varchar(6) NOT NULL DEFAULT 's/nº',
  `complement` varchar(50) NOT NULL DEFAULT '',
  `district` varchar(50) NOT NULL DEFAULT 'Não consta',
  `uf` varchar(2) NOT NULL DEFAULT 'PR',
  `city` varchar(50) NOT NULL DEFAULT 'Virmond',
  `user_created` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_user_created` (`user_created`),
  CONSTRAINT `fk_user_created` FOREIGN KEY (`user_created`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `stock` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `brand` int(11) NOT NULL,
  `category` int(11) NOT NULL,
  `product` int(11) NOT NULL,
  `supplier` int(11) NOT NULL,
  `type` int(11) NOT NULL,
  `extra` int(11) NOT NULL,
  `price` double NOT NULL,
  `quantity` int(11) NOT NULL,
  `user_created` int(11) NOT NULL,
  `sale_price` double DEFAULT NULL,
  `min_quantity` int(11) DEFAULT NULL,
  `branch_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_brand` (`brand`),
  KEY `fk_category` (`category`),
  KEY `fk_product` (`product`),
  KEY `fk_type` (`type`),
  KEY `fk_extra` (`extra`),
  KEY `fk_supplier` (`supplier`),
  KEY `fk_user` (`user_created`),
  KEY `idx_stock_branch` (`branch_id`),
  CONSTRAINT `fk_brand` FOREIGN KEY (`brand`) REFERENCES `brands` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_category` FOREIGN KEY (`category`) REFERENCES `categories` (`id`),
  CONSTRAINT `fk_extra` FOREIGN KEY (`extra`) REFERENCES `extras` (`id`),
  CONSTRAINT `fk_product` FOREIGN KEY (`product`) REFERENCES `products` (`id`),
  CONSTRAINT `fk_supplier` FOREIGN KEY (`supplier`) REFERENCES `suppliers` (`id`),
  CONSTRAINT `fk_type` FOREIGN KEY (`type`) REFERENCES `types` (`id`),
  CONSTRAINT `fk_user` FOREIGN KEY (`user_created`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `sales` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `price` double NOT NULL,
  `sale_date` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `user_sale` int(11) NOT NULL,
  `stock_id` int(11) DEFAULT NULL,
  `order_id` int(11) DEFAULT NULL,
  `pos_sale_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_user_sale` (`user_sale`),
  KEY `stock_id` (`stock_id`),
  KEY `pos_sale_id` (`pos_sale_id`),
  CONSTRAINT `fk_user_sale` FOREIGN KEY (`user_sale`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `ip` varchar(15) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  `expire` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `sessions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `user_id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `value` text NOT NULL,
  PRIMARY KEY (`user_id`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tracking_code` varchar(12) NOT NULL DEFAULT '',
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
  `deadline` date DEFAULT NULL,
  `checklist` text DEFAULT NULL,
  `approval` varchar(10) NOT NULL DEFAULT '',
  `approval_at` timestamp NULL DEFAULT NULL,
  `approval_ip` varchar(45) NOT NULL DEFAULT '',
  `delivered_at` timestamp NULL DEFAULT NULL,
  `warranty_until` date DEFAULT NULL,
  `warranty_of` int(11) DEFAULT NULL,
  `warranty_result` varchar(10) NOT NULL DEFAULT '',
  `warranty_note` varchar(255) NOT NULL DEFAULT '',
  `technician` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `payment_tracked` tinyint(1) NOT NULL DEFAULT 1,
  `branch_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order_client` (`client`),
  KEY `idx_order_user` (`user_created`),
  KEY `idx_tracking_code` (`tracking_code`),
  KEY `idx_warranty_of` (`warranty_of`),
  KEY `idx_order_technician` (`technician`),
  KEY `idx_orders_branch` (`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `order_parts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `description` varchar(255) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `cost` double NOT NULL DEFAULT 0,
  `partner_store` int(11) DEFAULT NULL,
  `partnership_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_part_order` (`order_id`),
  KEY `idx_part_partner` (`partner_store`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `order_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `status` varchar(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_history_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `admin_notices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `module_key` varchar(30) NOT NULL DEFAULT '',
  `action` varchar(20) NOT NULL,
  `message` varchar(400) NOT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `actor_name` varchar(80) NOT NULL DEFAULT '',
  `sent_email` tinyint(1) NOT NULL DEFAULT 0,
  `sent_whatsapp` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notice_read` (`read_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `audit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` varchar(40) NOT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `details` varchar(500) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_store` (`store_id`,`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `branches` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `name` varchar(80) NOT NULL,
  `document` varchar(30) NOT NULL DEFAULT '',
  `phone` varchar(30) NOT NULL DEFAULT '',
  `address` varchar(200) NOT NULL DEFAULT '',
  `is_main` tinyint(1) NOT NULL DEFAULT 0,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_branch_store` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `cash_entries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `kind` varchar(10) NOT NULL,
  `category` varchar(30) NOT NULL,
  `description` varchar(200) NOT NULL DEFAULT '',
  `amount` decimal(12,2) NOT NULL,
  `due_date` date NOT NULL,
  `paid_at` date DEFAULT NULL,
  `method` varchar(20) NOT NULL DEFAULT '',
  `series` varchar(20) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  `session_id` int(11) DEFAULT NULL,
  `branch_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cash_store_paid` (`store_id`,`paid_at`),
  KEY `idx_cash_store_due` (`store_id`,`due_date`),
  KEY `idx_cash_entries_branch` (`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `cash_moves` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `session_id` int(11) NOT NULL,
  `store_id` int(11) NOT NULL,
  `type` varchar(12) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `reason` varchar(200) NOT NULL DEFAULT '',
  `user_id` int(11) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_moves_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `cash_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `opened_by` int(11) NOT NULL,
  `opened_at` datetime NOT NULL,
  `opening_cash` decimal(12,2) NOT NULL DEFAULT 0.00,
  `closed_by` int(11) DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `expected` text DEFAULT NULL,
  `counted` text DEFAULT NULL,
  `difference` decimal(12,2) DEFAULT NULL,
  `notes` varchar(500) NOT NULL DEFAULT '',
  `branch_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_session_store` (`store_id`,`closed_at`),
  KEY `idx_cash_sessions_branch` (`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `catalog_hidden` (
  `user_id` int(11) NOT NULL,
  `table_name` varchar(20) NOT NULL,
  `item_id` int(11) NOT NULL,
  PRIMARY KEY (`user_id`,`table_name`,`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `catalog_suggestions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `table_name` varchar(20) NOT NULL,
  `item_id` int(11) NOT NULL,
  `suggestion` varchar(150) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'pendente',
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `desktop_access_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_desktop_token_hash` (`token_hash`),
  KEY `idx_desktop_token_user_expiry` (`user_id`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `desktop_devices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `module_key` varchar(64) NOT NULL,
  `device_hash` char(64) NOT NULL,
  `device_name` varchar(100) NOT NULL DEFAULT '',
  `token_hash` char(64) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_desktop_device_user_module` (`user_id`,`module_key`),
  UNIQUE KEY `uq_desktop_device_token` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `desktop_login_attempts` (
  `attempt_key` char(64) NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `window_started_at` datetime NOT NULL,
  PRIMARY KEY (`attempt_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `module_key` varchar(30) NOT NULL,
  `kind` varchar(12) NOT NULL,
  `description` varchar(150) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item_invoice` (`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `invoices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `reference` varchar(7) NOT NULL,
  `due_date` date NOT NULL,
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` varchar(10) NOT NULL DEFAULT 'aberta',
  `paid_at` datetime DEFAULT NULL,
  `paid_note` varchar(200) NOT NULL DEFAULT '',
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_invoice_store` (`store_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `login` varchar(150) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_login` (`login`),
  KEY `idx_ip` (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `module_access` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `module_key` varchar(64) NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 0,
  `expires_at` datetime DEFAULT NULL,
  `changed_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_module_access_user_module` (`user_id`,`module_key`),
  KEY `idx_module_access_module_active` (`module_key`,`active`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `order_photos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `file` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_photo_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `order_signatures` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `image` mediumtext NOT NULL,
  `name` varchar(150) NOT NULL,
  `document` varchar(20) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `agent` varchar(255) NOT NULL DEFAULT '',
  `hash` char(64) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  `tech_user_id` int(11) DEFAULT NULL,
  `tech_name` varchar(150) NOT NULL DEFAULT '',
  `tech_image` mediumtext DEFAULT NULL,
  `tech_signed_at` datetime DEFAULT NULL,
  `tech_ip` varchar(45) NOT NULL DEFAULT '',
  `tech_hash` char(64) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_signature_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `partnerships` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `owner_store` int(11) NOT NULL,
  `partner_store` int(11) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'ativa',
  `branches` varchar(255) NOT NULL DEFAULT '',
  `show_quantity` tinyint(1) NOT NULL DEFAULT 1,
  `show_price` tinyint(1) NOT NULL DEFAULT 1,
  `note` varchar(200) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  `revoked_at` datetime DEFAULT NULL,
  `views` int(11) NOT NULL DEFAULT 0,
  `last_view` datetime DEFAULT NULL,
  `allow_use` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_partnership` (`owner_store`,`partner_store`),
  KEY `idx_partner` (`partner_store`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `ip` varchar(45) NOT NULL DEFAULT '',
  `expires` datetime NOT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `source` varchar(10) NOT NULL,
  `source_id` int(11) NOT NULL,
  `stage` varchar(10) NOT NULL DEFAULT '',
  `method` varchar(20) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `installments` tinyint(4) NOT NULL DEFAULT 1,
  `fee` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_at` datetime NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `canceled_at` datetime DEFAULT NULL,
  `canceled_by` int(11) DEFAULT NULL,
  `cancel_reason` varchar(200) NOT NULL DEFAULT '',
  `branch_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pay_source` (`source`,`source_id`),
  KEY `idx_pay_store_date` (`store_id`,`paid_at`),
  KEY `idx_pay_session` (`session_id`),
  KEY `idx_payments_branch` (`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `pos_sale_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sale_id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `description` varchar(200) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `unit_cost` decimal(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_pos_item_sale` (`sale_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `pos_sales` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `discount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL,
  `notes` varchar(200) NOT NULL DEFAULT '',
  `user_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `created` datetime NOT NULL,
  `canceled_at` datetime DEFAULT NULL,
  `canceled_by` int(11) DEFAULT NULL,
  `cancel_reason` varchar(200) NOT NULL DEFAULT '',
  `branch_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pos_store` (`store_id`,`created`),
  KEY `idx_pos_sales_branch` (`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `saas_modules` (
  `module_key` varchar(30) NOT NULL,
  `name` varchar(80) NOT NULL,
  `description` varchar(255) NOT NULL DEFAULT '',
  `setup_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `monthly_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `sort` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`module_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `type` varchar(20) NOT NULL,
  `quantity` int(11) NOT NULL,
  `balance` int(11) DEFAULT NULL,
  `unit_cost` double DEFAULT NULL,
  `ref` varchar(40) NOT NULL DEFAULT '',
  `note` varchar(200) NOT NULL DEFAULT '',
  `user_id` int(11) NOT NULL DEFAULT 0,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  `branch_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mov_item` (`stock_id`,`id`),
  KEY `idx_mov_store` (`store_id`,`created`),
  KEY `idx_stock_movements_branch` (`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `stock_purchase_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `purchase_id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `description` varchar(200) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_cost` decimal(12,2) NOT NULL,
  `old_cost` decimal(12,2) DEFAULT NULL,
  `new_cost` decimal(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_purchase_items` (`purchase_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `stock_purchases` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `supplier_id` int(11) DEFAULT NULL,
  `invoice` varchar(60) NOT NULL DEFAULT '',
  `purchase_date` date NOT NULL,
  `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `cash_entry_id` int(11) DEFAULT NULL,
  `notes` varchar(200) NOT NULL DEFAULT '',
  `user_id` int(11) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  `branch_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_purchase_store` (`store_id`,`purchase_date`),
  KEY `idx_stock_purchases_branch` (`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `stock_transfer_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transfer_id` int(11) NOT NULL,
  `from_stock` int(11) NOT NULL,
  `to_stock` int(11) NOT NULL,
  `description` varchar(200) NOT NULL,
  `quantity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_transfer_items` (`transfer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `stock_transfers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `store_id` int(11) NOT NULL,
  `from_branch` int(11) NOT NULL,
  `to_branch` int(11) NOT NULL,
  `notes` varchar(200) NOT NULL DEFAULT '',
  `user_id` int(11) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_transfer_store` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `store_modules` (
  `store_id` int(11) NOT NULL,
  `module_key` varchar(30) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'trial',
  `trial_until` date DEFAULT NULL,
  `activated_at` datetime DEFAULT NULL,
  `setup_charged` tinyint(1) NOT NULL DEFAULT 0,
  `canceled_at` datetime DEFAULT NULL,
  `requested_at` datetime DEFAULT NULL,
  PRIMARY KEY (`store_id`,`module_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `user_branches` (
  `user_id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL,
  PRIMARY KEY (`user_id`,`branch_id`)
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


-- ---------------------------------------------------------------------
-- 2. COLUNAS E ÍNDICES QUE FALTAM NAS TABELAS QUE JÁ EXISTIAM
-- ---------------------------------------------------------------------

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `name` varchar(50) NOT NULL,
  ADD COLUMN IF NOT EXISTS `email` varchar(100) NOT NULL,
  ADD COLUMN IF NOT EXISTS `user` varchar(30) NOT NULL,
  ADD COLUMN IF NOT EXISTS `password` varchar(100) NOT NULL,
  ADD COLUMN IF NOT EXISTS `level` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `status` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `modified` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `store_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `role` varchar(10) NOT NULL DEFAULT 'dono',
  ADD COLUMN IF NOT EXISTS `terms_accepted_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `terms_version` varchar(20) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `signature` mediumtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `signature_at` datetime DEFAULT NULL,
  ADD UNIQUE INDEX IF NOT EXISTS `user` (`user`),
  ADD UNIQUE INDEX IF NOT EXISTS `email` (`email`),
  ADD INDEX IF NOT EXISTS `idx_users_store` (`store_id`);

ALTER TABLE `brands`
  ADD COLUMN IF NOT EXISTS `brand` varchar(30) NOT NULL,
  ADD COLUMN IF NOT EXISTS `owner` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `active` tinyint(1) NOT NULL DEFAULT 1,
  ADD INDEX IF NOT EXISTS `idx_owner` (`owner`);

ALTER TABLE `categories`
  ADD COLUMN IF NOT EXISTS `category` varchar(30) NOT NULL,
  ADD COLUMN IF NOT EXISTS `owner` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `active` tinyint(1) NOT NULL DEFAULT 1,
  ADD INDEX IF NOT EXISTS `idx_owner` (`owner`);

ALTER TABLE `extras`
  ADD COLUMN IF NOT EXISTS `extra` text NOT NULL,
  ADD COLUMN IF NOT EXISTS `owner` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `active` tinyint(1) NOT NULL DEFAULT 1,
  ADD INDEX IF NOT EXISTS `idx_owner` (`owner`);

ALTER TABLE `products`
  ADD COLUMN IF NOT EXISTS `product` varchar(50) NOT NULL,
  ADD COLUMN IF NOT EXISTS `owner` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `active` tinyint(1) NOT NULL DEFAULT 1,
  ADD INDEX IF NOT EXISTS `idx_owner` (`owner`);

ALTER TABLE `suppliers`
  ADD COLUMN IF NOT EXISTS `supplier` varchar(50) NOT NULL,
  ADD COLUMN IF NOT EXISTS `owner` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `active` tinyint(1) NOT NULL DEFAULT 1,
  ADD INDEX IF NOT EXISTS `idx_owner` (`owner`);

ALTER TABLE `types`
  ADD COLUMN IF NOT EXISTS `type` varchar(30) NOT NULL,
  ADD COLUMN IF NOT EXISTS `owner` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `active` tinyint(1) NOT NULL DEFAULT 1,
  ADD INDEX IF NOT EXISTS `idx_owner` (`owner`);

ALTER TABLE `clients`
  ADD COLUMN IF NOT EXISTS `name` varchar(150) NOT NULL,
  ADD COLUMN IF NOT EXISTS `cpf` varchar(18) NOT NULL,
  ADD COLUMN IF NOT EXISTS `email` varchar(150) NOT NULL DEFAULT 'Não consta',
  ADD COLUMN IF NOT EXISTS `phone` varchar(15) NOT NULL,
  ADD COLUMN IF NOT EXISTS `cep` varchar(12) NOT NULL DEFAULT 'Não consta',
  ADD COLUMN IF NOT EXISTS `street` varchar(50) NOT NULL DEFAULT 'Não consta',
  ADD COLUMN IF NOT EXISTS `number` varchar(6) NOT NULL DEFAULT 's/nº',
  ADD COLUMN IF NOT EXISTS `complement` varchar(50) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `district` varchar(50) NOT NULL DEFAULT 'Não consta',
  ADD COLUMN IF NOT EXISTS `uf` varchar(2) NOT NULL DEFAULT 'PR',
  ADD COLUMN IF NOT EXISTS `city` varchar(50) NOT NULL DEFAULT 'Virmond',
  ADD COLUMN IF NOT EXISTS `user_created` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `notes` text DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `fk_user_created` (`user_created`);

ALTER TABLE `stock`
  ADD COLUMN IF NOT EXISTS `brand` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `category` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `product` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `supplier` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `type` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `extra` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `price` double NOT NULL,
  ADD COLUMN IF NOT EXISTS `quantity` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `user_created` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `sale_price` double DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `min_quantity` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `branch_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `fk_brand` (`brand`),
  ADD INDEX IF NOT EXISTS `fk_category` (`category`),
  ADD INDEX IF NOT EXISTS `fk_product` (`product`),
  ADD INDEX IF NOT EXISTS `fk_type` (`type`),
  ADD INDEX IF NOT EXISTS `fk_extra` (`extra`),
  ADD INDEX IF NOT EXISTS `fk_supplier` (`supplier`),
  ADD INDEX IF NOT EXISTS `fk_user` (`user_created`),
  ADD INDEX IF NOT EXISTS `idx_stock_branch` (`branch_id`);

ALTER TABLE `sales`
  ADD COLUMN IF NOT EXISTS `price` double NOT NULL,
  ADD COLUMN IF NOT EXISTS `sale_date` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  ADD COLUMN IF NOT EXISTS `user_sale` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `stock_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `order_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `pos_sale_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `fk_user_sale` (`user_sale`),
  ADD INDEX IF NOT EXISTS `stock_id` (`stock_id`),
  ADD INDEX IF NOT EXISTS `pos_sale_id` (`pos_sale_id`);

ALTER TABLE `sessions`
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `ip` varchar(15) NOT NULL,
  ADD COLUMN IF NOT EXISTS `token` varchar(255) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `expire` timestamp NULL DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `user_id` (`user_id`);

ALTER TABLE `settings`
  ADD COLUMN IF NOT EXISTS `value` text NOT NULL;

ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `tracking_code` varchar(12) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `client` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `product` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `imei` varchar(20) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `device_password` varchar(30) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `defect` text NOT NULL,
  ADD COLUMN IF NOT EXISTS `service` text NOT NULL,
  ADD COLUMN IF NOT EXISTS `price` double NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `notes` text DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `status` varchar(20) NOT NULL DEFAULT 'aberta',
  ADD COLUMN IF NOT EXISTS `user_created` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `finished_at` timestamp NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `deadline` date DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `checklist` text DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `approval` varchar(10) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `approval_at` timestamp NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `approval_ip` varchar(45) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `delivered_at` timestamp NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `warranty_until` date DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `warranty_of` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `warranty_result` varchar(10) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `warranty_note` varchar(255) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `technician` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `created_by` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `payment_tracked` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `branch_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_order_client` (`client`),
  ADD INDEX IF NOT EXISTS `idx_order_user` (`user_created`),
  ADD INDEX IF NOT EXISTS `idx_tracking_code` (`tracking_code`),
  ADD INDEX IF NOT EXISTS `idx_warranty_of` (`warranty_of`),
  ADD INDEX IF NOT EXISTS `idx_order_technician` (`technician`),
  ADD INDEX IF NOT EXISTS `idx_orders_branch` (`branch_id`);

ALTER TABLE `order_parts`
  ADD COLUMN IF NOT EXISTS `order_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `stock_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `description` varchar(255) NOT NULL,
  ADD COLUMN IF NOT EXISTS `quantity` int(11) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `cost` double NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `partner_store` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `partnership_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_part_order` (`order_id`),
  ADD INDEX IF NOT EXISTS `idx_part_partner` (`partner_store`);

ALTER TABLE `order_history`
  ADD COLUMN IF NOT EXISTS `order_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `status` varchar(20) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_history_order` (`order_id`);

ALTER TABLE `admin_notices`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `module_key` varchar(30) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `action` varchar(20) NOT NULL,
  ADD COLUMN IF NOT EXISTS `message` varchar(400) NOT NULL,
  ADD COLUMN IF NOT EXISTS `actor_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `actor_name` varchar(80) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `sent_email` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `sent_whatsapp` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `read_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_notice_read` (`read_at`);

ALTER TABLE `audit_log`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `action` varchar(40) NOT NULL,
  ADD COLUMN IF NOT EXISTS `entity_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `details` varchar(500) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `ip` varchar(45) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_audit_store` (`store_id`,`created`);

ALTER TABLE `branches`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `name` varchar(80) NOT NULL,
  ADD COLUMN IF NOT EXISTS `document` varchar(30) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `phone` varchar(30) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `address` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `is_main` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `active` tinyint(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_branch_store` (`store_id`);

ALTER TABLE `cash_entries`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `kind` varchar(10) NOT NULL,
  ADD COLUMN IF NOT EXISTS `category` varchar(30) NOT NULL,
  ADD COLUMN IF NOT EXISTS `description` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `amount` decimal(12,2) NOT NULL,
  ADD COLUMN IF NOT EXISTS `due_date` date NOT NULL,
  ADD COLUMN IF NOT EXISTS `paid_at` date DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `method` varchar(20) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `series` varchar(20) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `created_by` int(11) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `session_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `branch_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_cash_store_paid` (`store_id`,`paid_at`),
  ADD INDEX IF NOT EXISTS `idx_cash_store_due` (`store_id`,`due_date`),
  ADD INDEX IF NOT EXISTS `idx_cash_entries_branch` (`branch_id`);

ALTER TABLE `cash_moves`
  ADD COLUMN IF NOT EXISTS `session_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `type` varchar(12) NOT NULL,
  ADD COLUMN IF NOT EXISTS `amount` decimal(12,2) NOT NULL,
  ADD COLUMN IF NOT EXISTS `reason` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_moves_session` (`session_id`);

ALTER TABLE `cash_sessions`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `opened_by` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `opened_at` datetime NOT NULL,
  ADD COLUMN IF NOT EXISTS `opening_cash` decimal(12,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `closed_by` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `closed_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `expected` text DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `counted` text DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `difference` decimal(12,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `notes` varchar(500) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `branch_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_session_store` (`store_id`,`closed_at`),
  ADD INDEX IF NOT EXISTS `idx_cash_sessions_branch` (`branch_id`);

ALTER TABLE `catalog_suggestions`
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `table_name` varchar(20) NOT NULL,
  ADD COLUMN IF NOT EXISTS `item_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `suggestion` varchar(150) NOT NULL,
  ADD COLUMN IF NOT EXISTS `status` varchar(10) NOT NULL DEFAULT 'pendente',
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_status` (`status`);

ALTER TABLE `desktop_access_tokens`
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `token_hash` char(64) NOT NULL,
  ADD COLUMN IF NOT EXISTS `expires_at` datetime NOT NULL,
  ADD COLUMN IF NOT EXISTS `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `last_used_at` datetime DEFAULT NULL,
  ADD UNIQUE INDEX IF NOT EXISTS `uq_desktop_token_hash` (`token_hash`),
  ADD INDEX IF NOT EXISTS `idx_desktop_token_user_expiry` (`user_id`,`expires_at`);

ALTER TABLE `desktop_devices`
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `module_key` varchar(64) NOT NULL,
  ADD COLUMN IF NOT EXISTS `device_hash` char(64) NOT NULL,
  ADD COLUMN IF NOT EXISTS `device_name` varchar(100) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `token_hash` char(64) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `last_used_at` datetime DEFAULT NULL,
  ADD UNIQUE INDEX IF NOT EXISTS `uq_desktop_device_user_module` (`user_id`,`module_key`),
  ADD UNIQUE INDEX IF NOT EXISTS `uq_desktop_device_token` (`token_hash`);

ALTER TABLE `desktop_login_attempts`
  ADD COLUMN IF NOT EXISTS `attempts` int(11) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `window_started_at` datetime NOT NULL;

ALTER TABLE `invoice_items`
  ADD COLUMN IF NOT EXISTS `invoice_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `module_key` varchar(30) NOT NULL,
  ADD COLUMN IF NOT EXISTS `kind` varchar(12) NOT NULL,
  ADD COLUMN IF NOT EXISTS `description` varchar(150) NOT NULL,
  ADD COLUMN IF NOT EXISTS `amount` decimal(10,2) NOT NULL,
  ADD INDEX IF NOT EXISTS `idx_item_invoice` (`invoice_id`);

ALTER TABLE `invoices`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `reference` varchar(7) NOT NULL,
  ADD COLUMN IF NOT EXISTS `due_date` date NOT NULL,
  ADD COLUMN IF NOT EXISTS `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `status` varchar(10) NOT NULL DEFAULT 'aberta',
  ADD COLUMN IF NOT EXISTS `paid_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `paid_note` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_invoice_store` (`store_id`,`status`);

ALTER TABLE `login_attempts`
  ADD COLUMN IF NOT EXISTS `login` varchar(150) NOT NULL,
  ADD COLUMN IF NOT EXISTS `ip` varchar(45) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_login` (`login`),
  ADD INDEX IF NOT EXISTS `idx_ip` (`ip`);

ALTER TABLE `module_access`
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `module_key` varchar(64) NOT NULL,
  ADD COLUMN IF NOT EXISTS `active` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `expires_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `changed_by` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  ADD UNIQUE INDEX IF NOT EXISTS `uq_module_access_user_module` (`user_id`,`module_key`),
  ADD INDEX IF NOT EXISTS `idx_module_access_module_active` (`module_key`,`active`,`expires_at`);

ALTER TABLE `order_photos`
  ADD COLUMN IF NOT EXISTS `order_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `file` varchar(255) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_photo_order` (`order_id`);

ALTER TABLE `order_signatures`
  ADD COLUMN IF NOT EXISTS `order_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `image` mediumtext NOT NULL,
  ADD COLUMN IF NOT EXISTS `name` varchar(150) NOT NULL,
  ADD COLUMN IF NOT EXISTS `document` varchar(20) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `ip` varchar(45) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `agent` varchar(255) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `hash` char(64) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `tech_user_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `tech_name` varchar(150) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `tech_image` mediumtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `tech_signed_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `tech_ip` varchar(45) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `tech_hash` char(64) DEFAULT NULL,
  ADD UNIQUE INDEX IF NOT EXISTS `idx_signature_order` (`order_id`);

ALTER TABLE `partnerships`
  ADD COLUMN IF NOT EXISTS `owner_store` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `partner_store` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `status` varchar(10) NOT NULL DEFAULT 'ativa',
  ADD COLUMN IF NOT EXISTS `branches` varchar(255) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `show_quantity` tinyint(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `show_price` tinyint(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `note` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `created_by` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `revoked_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `views` int(11) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `last_view` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `allow_use` tinyint(1) NOT NULL DEFAULT 0,
  ADD UNIQUE INDEX IF NOT EXISTS `uq_partnership` (`owner_store`,`partner_store`),
  ADD INDEX IF NOT EXISTS `idx_partner` (`partner_store`,`status`);

ALTER TABLE `password_resets`
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `token_hash` char(64) NOT NULL,
  ADD COLUMN IF NOT EXISTS `ip` varchar(45) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `expires` datetime NOT NULL,
  ADD COLUMN IF NOT EXISTS `used` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD UNIQUE INDEX IF NOT EXISTS `token_hash` (`token_hash`),
  ADD INDEX IF NOT EXISTS `user_id` (`user_id`);

ALTER TABLE `payments`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `source` varchar(10) NOT NULL,
  ADD COLUMN IF NOT EXISTS `source_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `stage` varchar(10) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `method` varchar(20) NOT NULL,
  ADD COLUMN IF NOT EXISTS `amount` decimal(12,2) NOT NULL,
  ADD COLUMN IF NOT EXISTS `installments` tinyint(4) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `fee` decimal(12,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `paid_at` datetime NOT NULL,
  ADD COLUMN IF NOT EXISTS `session_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `canceled_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `canceled_by` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `cancel_reason` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `branch_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_pay_source` (`source`,`source_id`),
  ADD INDEX IF NOT EXISTS `idx_pay_store_date` (`store_id`,`paid_at`),
  ADD INDEX IF NOT EXISTS `idx_pay_session` (`session_id`),
  ADD INDEX IF NOT EXISTS `idx_payments_branch` (`branch_id`);

ALTER TABLE `pos_sale_items`
  ADD COLUMN IF NOT EXISTS `sale_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `stock_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `description` varchar(200) NOT NULL,
  ADD COLUMN IF NOT EXISTS `quantity` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `unit_price` decimal(12,2) NOT NULL,
  ADD COLUMN IF NOT EXISTS `unit_cost` decimal(12,2) NOT NULL DEFAULT 0.00,
  ADD INDEX IF NOT EXISTS `idx_pos_item_sale` (`sale_id`);

ALTER TABLE `pos_sales`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `client_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `subtotal` decimal(12,2) NOT NULL,
  ADD COLUMN IF NOT EXISTS `discount` decimal(12,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `total` decimal(12,2) NOT NULL,
  ADD COLUMN IF NOT EXISTS `notes` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `session_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `created` datetime NOT NULL,
  ADD COLUMN IF NOT EXISTS `canceled_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `canceled_by` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `cancel_reason` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `branch_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_pos_store` (`store_id`,`created`),
  ADD INDEX IF NOT EXISTS `idx_pos_sales_branch` (`branch_id`);

ALTER TABLE `saas_modules`
  ADD COLUMN IF NOT EXISTS `name` varchar(80) NOT NULL,
  ADD COLUMN IF NOT EXISTS `description` varchar(255) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `setup_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `monthly_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `active` tinyint(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `sort` int(11) NOT NULL DEFAULT 0;

ALTER TABLE `stock_movements`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `stock_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `type` varchar(20) NOT NULL,
  ADD COLUMN IF NOT EXISTS `quantity` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `balance` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `unit_cost` double DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ref` varchar(40) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `note` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `branch_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_mov_item` (`stock_id`,`id`),
  ADD INDEX IF NOT EXISTS `idx_mov_store` (`store_id`,`created`),
  ADD INDEX IF NOT EXISTS `idx_stock_movements_branch` (`branch_id`);

ALTER TABLE `stock_purchase_items`
  ADD COLUMN IF NOT EXISTS `purchase_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `stock_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `description` varchar(200) NOT NULL,
  ADD COLUMN IF NOT EXISTS `quantity` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `unit_cost` decimal(12,2) NOT NULL,
  ADD COLUMN IF NOT EXISTS `old_cost` decimal(12,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `new_cost` decimal(12,2) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_purchase_items` (`purchase_id`);

ALTER TABLE `stock_purchases`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `supplier_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `invoice` varchar(60) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `purchase_date` date NOT NULL,
  ADD COLUMN IF NOT EXISTS `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `cash_entry_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `notes` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD COLUMN IF NOT EXISTS `branch_id` int(11) DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_purchase_store` (`store_id`,`purchase_date`),
  ADD INDEX IF NOT EXISTS `idx_stock_purchases_branch` (`branch_id`);

ALTER TABLE `stock_transfer_items`
  ADD COLUMN IF NOT EXISTS `transfer_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `from_stock` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `to_stock` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `description` varchar(200) NOT NULL,
  ADD COLUMN IF NOT EXISTS `quantity` int(11) NOT NULL,
  ADD INDEX IF NOT EXISTS `idx_transfer_items` (`transfer_id`);

ALTER TABLE `stock_transfers`
  ADD COLUMN IF NOT EXISTS `store_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `from_branch` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `to_branch` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `notes` varchar(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `idx_transfer_store` (`store_id`);

ALTER TABLE `store_modules`
  ADD COLUMN IF NOT EXISTS `status` varchar(10) NOT NULL DEFAULT 'trial',
  ADD COLUMN IF NOT EXISTS `trial_until` date DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `activated_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `setup_charged` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `canceled_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `requested_at` datetime DEFAULT NULL;

ALTER TABLE `whatsapp_log`
  ADD COLUMN IF NOT EXISTS `user_id` int(11) NOT NULL,
  ADD COLUMN IF NOT EXISTS `order_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `status` varchar(30) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `phone` varchar(20) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `message` text NOT NULL,
  ADD COLUMN IF NOT EXISTS `ok` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `error` varchar(255) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `created` timestamp NOT NULL DEFAULT current_timestamp(),
  ADD INDEX IF NOT EXISTS `user_id` (`user_id`),
  ADD INDEX IF NOT EXISTS `order_id` (`order_id`);

-- Login com até 30 caracteres
ALTER TABLE `users` MODIFY COLUMN `user` varchar(30) NOT NULL;

ALTER TABLE `orders` ALTER `payment_tracked` SET DEFAULT 1;

-- ---------------------------------------------------------------------
-- 3. AJUSTES NOS DADOS QUE JÁ EXISTIAM
-- ---------------------------------------------------------------------

-- 3.1 Login: usuário com até 30 caracteres (já ajustado acima) e todo usuário antigo é dono da própria loja
UPDATE `users` SET `role` = 'dono' WHERE `store_id` IS NULL AND (`role` IS NULL OR `role` = '');

-- 3.2 O.S antigas: o técnico responsável e quem abriu passam a ser o dono da loja
UPDATE `orders` SET `technician` = `user_created` WHERE `technician` IS NULL;
UPDATE `orders` SET `created_by` = `user_created` WHERE `created_by` IS NULL;

-- 3.3 Garantia das O.S já entregues: data de entrega pelo histórico e prazo de garantia da loja (padrão 90 dias)
UPDATE `orders` o SET
    o.delivered_at = COALESCE((SELECT MAX(h.created_at) FROM `order_history` h WHERE h.order_id = o.id AND h.status = 'entregue'), o.finished_at)
WHERE o.status = 'entregue' AND o.delivered_at IS NULL;

UPDATE `orders` o SET
    o.warranty_until = DATE_ADD(DATE(o.delivered_at), INTERVAL COALESCE((SELECT CAST(s.value AS UNSIGNED) FROM `settings` s WHERE s.user_id = o.user_created AND s.name = 'warranty_days'), 90) DAY)
WHERE o.status = 'entregue' AND o.delivered_at IS NOT NULL AND o.warranty_until IS NULL;

-- 3.4 Código de acompanhamento das O.S antigas: o próprio sistema gera no primeiro acesso (código aleatório seguro)

-- 3.5 Catálogo (marcas, categorias, modelos...): corrige acentuação quebrada ("CÃ¢mera" => "Câmera")
UPDATE IGNORE `brands` t INNER JOIN (SELECT id FROM `brands` WHERE BINARY `brand` LIKE BINARY '%Ã%' OR BINARY `brand` LIKE BINARY '%Â%') x ON x.id = t.id SET t.`brand` = CONVERT(CAST(CONVERT(t.`brand` USING latin1) AS BINARY) USING utf8mb4) WHERE CONVERT(CAST(CONVERT(t.`brand` USING latin1) AS BINARY) USING utf8mb4) IS NOT NULL AND CONVERT(CAST(CONVERT(t.`brand` USING latin1) AS BINARY) USING utf8mb4) NOT LIKE '%?%';
UPDATE IGNORE `categories` t INNER JOIN (SELECT id FROM `categories` WHERE BINARY `category` LIKE BINARY '%Ã%' OR BINARY `category` LIKE BINARY '%Â%') x ON x.id = t.id SET t.`category` = CONVERT(CAST(CONVERT(t.`category` USING latin1) AS BINARY) USING utf8mb4) WHERE CONVERT(CAST(CONVERT(t.`category` USING latin1) AS BINARY) USING utf8mb4) IS NOT NULL AND CONVERT(CAST(CONVERT(t.`category` USING latin1) AS BINARY) USING utf8mb4) NOT LIKE '%?%';
UPDATE IGNORE `extras` t INNER JOIN (SELECT id FROM `extras` WHERE BINARY `extra` LIKE BINARY '%Ã%' OR BINARY `extra` LIKE BINARY '%Â%') x ON x.id = t.id SET t.`extra` = CONVERT(CAST(CONVERT(t.`extra` USING latin1) AS BINARY) USING utf8mb4) WHERE CONVERT(CAST(CONVERT(t.`extra` USING latin1) AS BINARY) USING utf8mb4) IS NOT NULL AND CONVERT(CAST(CONVERT(t.`extra` USING latin1) AS BINARY) USING utf8mb4) NOT LIKE '%?%';
UPDATE IGNORE `products` t INNER JOIN (SELECT id FROM `products` WHERE BINARY `product` LIKE BINARY '%Ã%' OR BINARY `product` LIKE BINARY '%Â%') x ON x.id = t.id SET t.`product` = CONVERT(CAST(CONVERT(t.`product` USING latin1) AS BINARY) USING utf8mb4) WHERE CONVERT(CAST(CONVERT(t.`product` USING latin1) AS BINARY) USING utf8mb4) IS NOT NULL AND CONVERT(CAST(CONVERT(t.`product` USING latin1) AS BINARY) USING utf8mb4) NOT LIKE '%?%';
UPDATE IGNORE `types` t INNER JOIN (SELECT id FROM `types` WHERE BINARY `type` LIKE BINARY '%Ã%' OR BINARY `type` LIKE BINARY '%Â%') x ON x.id = t.id SET t.`type` = CONVERT(CAST(CONVERT(t.`type` USING latin1) AS BINARY) USING utf8mb4) WHERE CONVERT(CAST(CONVERT(t.`type` USING latin1) AS BINARY) USING utf8mb4) IS NOT NULL AND CONVERT(CAST(CONVERT(t.`type` USING latin1) AS BINARY) USING utf8mb4) NOT LIKE '%?%';
UPDATE IGNORE `suppliers` t INNER JOIN (SELECT id FROM `suppliers` WHERE BINARY `supplier` LIKE BINARY '%Ã%' OR BINARY `supplier` LIKE BINARY '%Â%') x ON x.id = t.id SET t.`supplier` = CONVERT(CAST(CONVERT(t.`supplier` USING latin1) AS BINARY) USING utf8mb4) WHERE CONVERT(CAST(CONVERT(t.`supplier` USING latin1) AS BINARY) USING utf8mb4) IS NOT NULL AND CONVERT(CAST(CONVERT(t.`supplier` USING latin1) AS BINARY) USING utf8mb4) NOT LIKE '%?%';

-- 3.6 Filiais: cada loja ganha a "Matriz" e tudo o que já existe vai para ela
INSERT INTO `branches` (`store_id`, `name`, `document`, `phone`, `address`, `is_main`)
SELECT u.id, 'Matriz',
       COALESCE((SELECT s.value FROM `settings` s WHERE s.user_id = u.id AND s.name = 'store_document'), ''),
       COALESCE((SELECT s.value FROM `settings` s WHERE s.user_id = u.id AND s.name = 'store_phone'), ''),
       COALESCE((SELECT s.value FROM `settings` s WHERE s.user_id = u.id AND s.name = 'store_address'), ''),
       1
FROM `users` u
WHERE u.store_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM `branches` b WHERE b.store_id = u.id AND b.is_main = 1);

UPDATE `orders` t          INNER JOIN `branches` b ON b.store_id = t.user_created AND b.is_main = 1 SET t.branch_id = b.id WHERE t.branch_id IS NULL;
UPDATE `stock` t           INNER JOIN `branches` b ON b.store_id = t.user_created AND b.is_main = 1 SET t.branch_id = b.id WHERE t.branch_id IS NULL;
UPDATE `pos_sales` t       INNER JOIN `branches` b ON b.store_id = t.store_id     AND b.is_main = 1 SET t.branch_id = b.id WHERE t.branch_id IS NULL;
UPDATE `payments` t        INNER JOIN `branches` b ON b.store_id = t.store_id     AND b.is_main = 1 SET t.branch_id = b.id WHERE t.branch_id IS NULL;
UPDATE `cash_sessions` t   INNER JOIN `branches` b ON b.store_id = t.store_id     AND b.is_main = 1 SET t.branch_id = b.id WHERE t.branch_id IS NULL;
UPDATE `stock_purchases` t INNER JOIN `branches` b ON b.store_id = t.store_id     AND b.is_main = 1 SET t.branch_id = b.id WHERE t.branch_id IS NULL;
UPDATE `stock_movements` t INNER JOIN `branches` b ON b.store_id = t.store_id     AND b.is_main = 1 SET t.branch_id = b.id WHERE t.branch_id IS NULL;

-- 3.7 Módulos da assinatura (preços de sugestão; altere em Administração > Módulos e preços)
INSERT IGNORE INTO `saas_modules` (`module_key`, `name`, `description`, `setup_fee`, `monthly_fee`, `active`, `sort`) VALUES
('estoque', 'Estoque e PDV', 'Controle de peças, custo e venda, compras, reposição e venda de balcão com recibo.', 49.90, 29.90, 1, 1),
('financeiro', 'Financeiro e caixa', 'Caixa do dia, fluxo de caixa, contas a pagar e receber, relatórios e taxa da maquininha.', 49.90, 29.90, 1, 2),
('whatsapp', 'WhatsApp automático', 'Mensagens automáticas a cada mudança da O.S, orçamento e via do cliente pelo WhatsApp da loja.', 69.90, 39.90, 1, 3),
('acompanhamento', 'Acompanhamento em tempo real', 'Página para o cliente acompanhar a O.S, aprovar orçamento e assinar a via digital.', 29.90, 19.90, 1, 4),
('antivirus', 'App de remoção de vírus', 'Programa para Windows que limpa celulares Android conectados no computador da loja.', 99.90, 29.90, 1, 5),
('filiais', 'Filiais', 'Outras unidades da loja com estoque, caixa e O.S próprios, transferência de peças e financeiro por filial. Mensalidade por filial extra (a matriz já está incluída).', 49.90, 39.90, 1, 6);

-- 3.8 Lojas que já existem: 14 dias de teste de todos os módulos (a conta do administrador tem tudo liberado sem isso)
INSERT IGNORE INTO `store_modules` (`store_id`, `module_key`, `status`, `trial_until`)
SELECT u.id, m.module_key, 'trial', DATE_ADD(CURDATE(), INTERVAL 14 DAY)
FROM `users` u CROSS JOIN `saas_modules` m
WHERE u.store_id IS NULL AND u.level <> 1;

SET FOREIGN_KEY_CHECKS = 1;

-- Fim. Depois de rodar, entre no sistema: o restante (código de parceria, etc.) é criado sozinho.
