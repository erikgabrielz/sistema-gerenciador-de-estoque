<?php

    // Links de redefinição de senha ("Esqueceu a senha?")
    // O link leva um código aleatório; no banco fica só o hash dele.
    class PasswordReset extends Model{

        private $table = "password_resets";
        private static $installed = false;

        const MINUTES = 30;

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                $this->connect->exec("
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
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // Cria um link novo (os anteriores do usuário deixam de valer) e devolve o código
        public function create($user_id, $ip){
            $sql = $this->connect->prepare("DELETE FROM ".$this->table." WHERE user_id = :user_id");
            $sql->bindValue(":user_id", $user_id);
            $sql->execute();

            $token = bin2hex(random_bytes(32));

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." (user_id, token_hash, ip, expires) VALUES (:user_id, :token_hash, :ip, :expires)");
            $sql->bindValue(":user_id", $user_id);
            $sql->bindValue(":token_hash", hash("sha256", $token));
            $sql->bindValue(":ip", $ip);
            $sql->bindValue(":expires", date("Y-m-d H:i:s", strtotime("+".self::MINUTES." minutes")));
            $sql->execute();

            return $token;
        }

        // Link válido (não usado e dentro do prazo) com os dados do usuário
        public function find($token){
            if(!preg_match('/^[a-f0-9]{64}$/', (string) $token)){
                return false;
            }

            $sql = $this->connect->prepare("
                SELECT r.id, r.user_id, u.name, u.user, u.email
                FROM ".$this->table." r
                INNER JOIN users u ON u.id = r.user_id
                WHERE r.token_hash = :token_hash AND r.used = 0 AND r.expires > NOW() AND u.status = 1
            ");
            $sql->bindValue(":token_hash", hash("sha256", $token));
            $sql->execute();

            return $sql->fetch();
        }

        // Depois de usado, o link (e qualquer outro do usuário) não vale mais
        public function finish($user_id){
            $sql = $this->connect->prepare("DELETE FROM ".$this->table." WHERE user_id = :user_id");
            $sql->bindValue(":user_id", $user_id);
            $sql->execute();
        }

        // Pedidos feitos por este IP nos últimos minutos (contra abuso)
        public function recentByIp($ip, $minutes = 15){
            $sql = $this->connect->prepare("SELECT COUNT(*) FROM ".$this->table." WHERE ip = :ip AND created > (NOW() - INTERVAL ".(int) $minutes." MINUTE)");
            $sql->bindValue(":ip", $ip);
            $sql->execute();

            return (int) $sql->fetchColumn();
        }
    }
?>
