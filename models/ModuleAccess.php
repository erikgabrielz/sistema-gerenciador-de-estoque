<?php

    class ModuleAccess extends Model{

        const ANDROID_CLEANER = "android_cleaner";
        public function __construct(){
            ob_start();
            parent::__construct();
            $connectionOutput = ob_get_clean();

            if(!($this->connect instanceof PDO)){
                if($connectionOutput !== ""){
                    error_log("ModuleAccess database connection: ".strip_tags($connectionOutput));
                }
                throw new RuntimeException("A conexão com o banco de dados não está disponível.");
            }

            $this->connect->exec("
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
                  UNIQUE KEY `uq_module_access_user_module` (`user_id`, `module_key`),
                  KEY `idx_module_access_module_active` (`module_key`, `active`, `expires_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `desktop_access_tokens` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `token_hash` char(64) NOT NULL,
                  `expires_at` datetime NOT NULL,
                  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                  `last_used_at` datetime DEFAULT NULL,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uq_desktop_token_hash` (`token_hash`),
                  KEY `idx_desktop_token_user_expiry` (`user_id`, `expires_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `desktop_login_attempts` (
                  `attempt_key` char(64) NOT NULL,
                  `attempts` int(11) NOT NULL DEFAULT 0,
                  `window_started_at` datetime NOT NULL,
                  PRIMARY KEY (`attempt_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
            $this->connect->exec("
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
                  UNIQUE KEY `uq_desktop_device_user_module` (`user_id`, `module_key`),
                  UNIQUE KEY `uq_desktop_device_token` (`token_hash`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
        }

        public function accountForLogin($login){
            $sql = $this->connect->prepare("
                SELECT id, password, status
                FROM users
                WHERE `user` = :username OR email = :email
                LIMIT 1
            ");
            $sql->execute([":username" => $login, ":email" => $login]);

            return $sql->fetch();
        }

        public function isLoginAllowed($attemptKey){
            $sql = $this->connect->prepare("
                SELECT attempts, window_started_at
                FROM desktop_login_attempts
                WHERE attempt_key = :attempt_key
            ");
            $sql->execute([":attempt_key" => $attemptKey]);
            $attempt = $sql->fetch();

            if(empty($attempt)){
                return true;
            }

            if(strtotime($attempt['window_started_at']) <= time() - 900){
                return true;
            }

            return (int) $attempt['attempts'] < 10;
        }

        public function recordFailedLogin($attemptKey){
            $sql = $this->connect->prepare("
                INSERT INTO desktop_login_attempts (attempt_key, attempts, window_started_at)
                VALUES (:attempt_key, 1, NOW())
                ON DUPLICATE KEY UPDATE
                  attempts = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE), 1, attempts + 1),
                  window_started_at = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE), NOW(), window_started_at)
            ");
            $sql->execute([":attempt_key" => $attemptKey]);
        }

        public function clearFailedLogins($attemptKey){
            $sql = $this->connect->prepare("DELETE FROM desktop_login_attempts WHERE attempt_key = :attempt_key");
            $sql->execute([":attempt_key" => $attemptKey]);
        }

        public function purgeExpiredRecords(){
            $this->connect->exec("DELETE FROM desktop_access_tokens WHERE expires_at <= NOW()");
            $this->connect->exec("DELETE FROM desktop_login_attempts WHERE window_started_at <= DATE_SUB(NOW(), INTERVAL 1 DAY)");
        }

        public function isActive($userId, $moduleKey = self::ANDROID_CLEANER){
            $sql = $this->connect->prepare("
                SELECT 1
                FROM module_access
                WHERE user_id = :user_id
                  AND module_key = :module_key
                  AND active = 1
                  AND (expires_at IS NULL OR expires_at > NOW())
                LIMIT 1
            ");
            $sql->execute([":user_id" => $userId, ":module_key" => $moduleKey]);

            return (bool) $sql->fetchColumn();
        }

        public function claimDevice($userId, $deviceHash, $deviceName, $tokenHash){
            $sql = $this->connect->prepare("
                INSERT INTO desktop_devices (user_id, module_key, device_hash, device_name, token_hash, last_used_at)
                VALUES (:user_id, :module_key, :device_hash, :device_name, :token_hash, NOW())
                ON DUPLICATE KEY UPDATE
                  token_hash = IF(device_hash = VALUES(device_hash), VALUES(token_hash), token_hash),
                  device_name = IF(device_hash = VALUES(device_hash), VALUES(device_name), device_name),
                  last_used_at = IF(device_hash = VALUES(device_hash), NOW(), last_used_at)
            ");
            $sql->execute([
                ":user_id" => $userId,
                ":module_key" => self::ANDROID_CLEANER,
                ":device_hash" => $deviceHash,
                ":device_name" => mb_substr($deviceName, 0, 100),
                ":token_hash" => $tokenHash
            ]);

            $check = $this->connect->prepare("
                SELECT device_hash
                FROM desktop_devices
                WHERE user_id = :user_id AND module_key = :module_key
                LIMIT 1
            ");
            $check->execute([":user_id" => $userId, ":module_key" => self::ANDROID_CLEANER]);
            $registeredHash = $check->fetchColumn();

            return is_string($registeredHash) && hash_equals($registeredHash, $deviceHash);
        }

        public function authorizedUser($tokenHash, $deviceHash){
            $sql = $this->connect->prepare("
                SELECT d.id AS device_id, d.user_id
                FROM desktop_devices d
                INNER JOIN users u ON u.id = d.user_id AND u.status = 1
                INNER JOIN module_access m ON m.user_id = d.user_id
                  AND m.module_key = :module_key
                  AND m.active = 1
                  AND (m.expires_at IS NULL OR m.expires_at > NOW())
                WHERE d.module_key = :device_module
                  AND d.token_hash = :token_hash
                  AND d.device_hash = :device_hash
                LIMIT 1
            ");
            $sql->execute([
                ":module_key" => self::ANDROID_CLEANER,
                ":device_module" => self::ANDROID_CLEANER,
                ":token_hash" => $tokenHash,
                ":device_hash" => $deviceHash
            ]);
            $result = $sql->fetch();

            if(!empty($result)){
                $update = $this->connect->prepare("UPDATE desktop_devices SET last_used_at = NOW() WHERE id = :id");
                $update->execute([":id" => $result['device_id']]);
            }

            return $result;
        }

        public function revokeToken($tokenHash){
            $sql = $this->connect->prepare("UPDATE desktop_devices SET token_hash = NULL WHERE token_hash = :token_hash");
            $sql->execute([":token_hash" => $tokenHash]);
        }

        public function releaseDevice($userId){
            $sql = $this->connect->prepare("
                DELETE FROM desktop_devices
                WHERE user_id = :user_id AND module_key = :module_key
            ");
            $sql->execute([":user_id" => $userId, ":module_key" => self::ANDROID_CLEANER]);

            return $sql->rowCount();
        }

        public function usersWithAndroidAccess(){
            $sql = $this->connect->prepare("
                SELECT u.id, u.name, u.user, u.email, u.status AS account_status,
                       m.active, m.expires_at, d.device_name, d.created_at AS device_bound_at,
                       d.last_used_at AS device_last_used_at
                FROM users u
                LEFT JOIN module_access m ON m.user_id = u.id AND m.module_key = :module_key
                LEFT JOIN desktop_devices d ON d.user_id = u.id AND d.module_key = :device_module
                ORDER BY u.name, u.id
            ");
            $sql->execute([
                ":module_key" => self::ANDROID_CLEANER,
                ":device_module" => self::ANDROID_CLEANER
            ]);

            return $sql->fetchAll();
        }

        public function userExists($userId){
            $sql = $this->connect->prepare("SELECT 1 FROM users WHERE id = :user_id LIMIT 1");
            $sql->execute([":user_id" => $userId]);

            return (bool) $sql->fetchColumn();
        }

        public function setAndroidAccess($userId, $active, $expiresAt, $adminId){
            $sql = $this->connect->prepare("
                INSERT INTO module_access (user_id, module_key, active, expires_at, changed_by)
                VALUES (:user_id, :module_key, :active, :expires_at, :changed_by)
                ON DUPLICATE KEY UPDATE
                  active = VALUES(active),
                  expires_at = VALUES(expires_at),
                  changed_by = VALUES(changed_by)
            ");
            $sql->execute([
                ":user_id" => $userId,
                ":module_key" => self::ANDROID_CLEANER,
                ":active" => $active ? 1 : 0,
                ":expires_at" => $expiresAt,
                ":changed_by" => $adminId
            ]);
        }
    }
?>
