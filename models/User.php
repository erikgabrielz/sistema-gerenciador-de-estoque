<?php

    class User extends Model{
        private static $installed = false;

        const MAX_ATTEMPTS_LOGIN = 5;   // erros seguidos por usuário em 15 minutos
        const MAX_ATTEMPTS_IP = 15;     // erros por IP em 15 minutos

        // ---------- Assinatura do técnico ----------

        public function signatureOf($userId){
            $sql = $this->connect->prepare("SELECT signature, signature_at FROM users WHERE id = :id");
            $sql->execute([":id" => (int) $userId]);
            $row = $sql->fetch();
            return $row && !empty($row['signature']) ? $row : null;
        }

        public function saveSignature($userId, $image){
            $sql = $this->connect->prepare("UPDATE users SET signature = :s, signature_at = ".($image === null ? "NULL" : "NOW()")." WHERE id = :id");
            return $sql->execute([":s" => $image, ":id" => (int) $userId]);
        }

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                // Usuário com mais de 4 letras (login também pelo e-mail)
                $column = $this->connect->query("SHOW COLUMNS FROM users LIKE 'user'")->fetch();
                if($column && stripos($column['Type'], "varchar(4)") !== false){
                    $this->connect->exec("ALTER TABLE users MODIFY `user` varchar(30) NOT NULL");
                }

                // Equipe: store_id vazio = dono da loja (a loja é ele); preenchido = funcionário daquela loja
                $columns = array_column($this->connect->query("SHOW COLUMNS FROM users")->fetchAll(), "Field");
                if(!in_array("store_id", $columns)){
                    $this->connect->exec("ALTER TABLE users ADD `store_id` int(11) NULL DEFAULT NULL, ADD `role` varchar(10) NOT NULL DEFAULT 'dono', ADD KEY `idx_users_store` (`store_id`)");
                }

                // Assinatura do técnico: desenhada uma vez e usada nas O.S seguintes
                if(!in_array("signature", $columns)){
                    $this->connect->exec("ALTER TABLE users ADD `signature` mediumtext NULL, ADD `signature_at` datetime NULL DEFAULT NULL");
                }

                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `login_attempts` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `login` varchar(150) NOT NULL,
                      `ip` varchar(45) NOT NULL,
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      PRIMARY KEY (`id`),
                      KEY `idx_login` (`login`),
                      KEY `idx_ip` (`ip`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");

                self::$installed = true;
            }
        }

        // Regra de senha nova: 8 a 72 caracteres, com letra e número. Devolve o problema ou null.
        public static function passwordProblem($password){
            if(strlen($password) < 8){
                return "A senha precisa ter pelo menos 8 caracteres.";
            }

            if(strlen($password) > 72){
                return "A senha pode ter no máximo 72 caracteres.";
            }

            if(!preg_match('/[A-Za-zÀ-ÿ]/u', $password) || !preg_match('/\d/', $password)){
                return "Use letras e números na senha.";
            }

            return null;
        }

        // Login pelo nome de usuário ou pelo e-mail
        public function getByLogin($login){
            $sql = $this->connect->prepare("SELECT * FROM users WHERE `user` = :user OR LOWER(email) = LOWER(:email) LIMIT 1");
            $sql->bindValue(":user", $login);
            $sql->bindValue(":email", $login);
            $sql->execute();

            return $sql->fetch();
        }

        // ---------- Limite de tentativas ----------

        public function tooManyAttempts($login, $ip){
            $sql = $this->connect->prepare("
                SELECT SUM(LOWER(login) = LOWER(:login)) AS by_login, COUNT(*) AS by_ip
                FROM login_attempts WHERE ip = :ip AND created > (NOW() - INTERVAL 15 MINUTE)
            ");
            $sql->bindValue(":login", $login);
            $sql->bindValue(":ip", $ip);
            $sql->execute();
            $row = $sql->fetch();

            $byLogin = $this->connect->prepare("SELECT COUNT(*) FROM login_attempts WHERE LOWER(login) = LOWER(:login) AND created > (NOW() - INTERVAL 15 MINUTE)");
            $byLogin->bindValue(":login", $login);
            $byLogin->execute();

            return (int) $byLogin->fetchColumn() >= self::MAX_ATTEMPTS_LOGIN || (int) $row['by_ip'] >= self::MAX_ATTEMPTS_IP;
        }

        public function addAttempt($login, $ip){
            $sql = $this->connect->prepare("INSERT INTO login_attempts (login, ip) VALUES (:login, :ip)");
            $sql->bindValue(":login", mb_substr($login, 0, 150));
            $sql->bindValue(":ip", mb_substr($ip, 0, 45));
            $sql->execute();

            // Limpeza dos registros antigos
            $this->connect->exec("DELETE FROM login_attempts WHERE created < (NOW() - INTERVAL 1 DAY)");
        }

        public function clearAttempts($login){
            $sql = $this->connect->prepare("DELETE FROM login_attempts WHERE LOWER(login) = LOWER(:login)");
            $sql->bindValue(":login", $login);
            $sql->execute();
        }
        public function getUser($user){
            $response = false;

            $sql = $this->connect->prepare("SELECT * FROM users WHERE user = :user");
            $sql->bindParam(":user", $user);
            $sql->execute();

            if($sql->rowCount() > 0){
                $response = $sql->fetch();
            }else{
                $response = false;
            }

            return $response;
        }

        public function updateEmail($id, $email){
            $response = false;

            $sql = $this->connect->prepare("UPDATE users SET `email` = :email, modified = NOW() WHERE id = :id");
            $sql->bindParam(":id", $id);
            $sql->bindParam(":email", $email);

            if($sql->execute()){
                $response = true;
                $_SESSION['email'] = $email;
            }

            return $response;
        }

        public function updatePassword($id, $password){
            $response = false;

            $sql = $this->connect->prepare("UPDATE users SET `password` = :password, modified = NOW() WHERE id = :id");

            $sql->bindParam(":id", $id);
            $sql->bindParam(":password", $password);

            if($sql->execute()){
                $response = true;
            }

            return $response;
        }
    
        // "Esqueceu a senha?": o usuário e o e-mail precisam ser da mesma conta ativa
        public function getByUserAndEmail($user, $email){
            $sql = $this->connect->prepare("SELECT * FROM users WHERE user = :user AND LOWER(email) = LOWER(:email) AND status = 1");
            $sql->bindValue(":user", $user);
            $sql->bindValue(":email", $email);
            $sql->execute();

            return $sql->fetch();
        }

        public function getById($id){
            $sql = $this->connect->prepare("SELECT * FROM users WHERE id = :id");
            $sql->bindValue(":id", $id);
            $sql->execute();

            return $sql->fetch();
        }

        public function updateName($id, $name){
            $sql = $this->connect->prepare("UPDATE users SET `name` = :name, modified = NOW() WHERE id = :id");
            $sql->bindValue(":id", $id);
            $sql->bindValue(":name", $name);

            if($sql->execute()){
                $_SESSION['name'] = $name;
                return true;
            }

            return false;
        }

        // ---------- Equipe ----------

        // Loja de um usuário (o dono é a própria loja)
        public static function storeOf($user){
            return !empty($user['store_id']) ? (int) $user['store_id'] : (int) $user['id'];
        }

        // Dono + funcionários da loja
        public function members($store){
            $sql = $this->connect->prepare("
                SELECT u.id, u.name, u.user, u.email, u.status, u.role, u.store_id,
                       (SELECT MAX(s.created) FROM sessions s WHERE s.user_id = u.id) AS last_login
                FROM users u
                WHERE u.id = :store OR u.store_id = :store2
                ORDER BY u.store_id IS NOT NULL, u.name
            ");
            $sql->bindValue(":store", (int) $store);
            $sql->bindValue(":store2", (int) $store);
            $sql->execute();

            return $sql->fetchAll();
        }

        // Funcionário da loja (nunca o dono)
        public function member($store, $id){
            $sql = $this->connect->prepare("SELECT * FROM users WHERE id = :id AND store_id = :store");
            $sql->bindValue(":id", (int) $id);
            $sql->bindValue(":store", (int) $store);
            $sql->execute();

            return $sql->fetch();
        }

        public function loginTaken($user, $email, $ignoreId = 0){
            $sql = $this->connect->prepare("SELECT id, user, email FROM users WHERE (user = :user OR LOWER(email) = LOWER(:email)) AND id <> :ignore LIMIT 1");
            $sql->bindValue(":user", $user);
            $sql->bindValue(":email", $email);
            $sql->bindValue(":ignore", (int) $ignoreId);
            $sql->execute();

            return $sql->fetch();
        }

        public function addMember($store, $name, $user, $email, $role, $password){
            $columns = array_column($this->connect->query("SHOW COLUMNS FROM users")->fetchAll(), "Field");

            $fields = ["name" => $name, "user" => $user, "email" => $email, "password" => password_hash($password, PASSWORD_DEFAULT), "status" => 1, "level" => 2, "store_id" => (int) $store, "role" => $role];
            if(in_array("created", $columns)){
                $fields["created"] = date("Y-m-d H:i:s");
            }
            if(in_array("modified", $columns)){
                $fields["modified"] = date("Y-m-d H:i:s");
            }

            $names = array_keys($fields);
            $sql = $this->connect->prepare("INSERT INTO users (`".implode("`, `", $names)."`) VALUES (:".implode(", :", $names).")");
            foreach($fields as $key => $value){
                $sql->bindValue(":".$key, $value);
            }

            return $sql->execute() ? (int) $this->connect->lastInsertId() : false;
        }

        public function updateMember($store, $id, $values){
            $allowed = array_intersect_key($values, array_flip(["role", "status", "name"]));
            if(empty($allowed)){
                return false;
            }

            $set = implode(", ", array_map(function($key){ return "`".$key."` = :".$key; }, array_keys($allowed)));
            $sql = $this->connect->prepare("UPDATE users SET ".$set." WHERE id = :id AND store_id = :store");
            foreach($allowed as $key => $value){
                $sql->bindValue(":".$key, $value);
            }
            $sql->bindValue(":id", (int) $id);
            $sql->bindValue(":store", (int) $store);
            $sql->execute();

            return $sql->rowCount() > 0;
        }

        // Bloqueia / libera a conta da loja (dono). Funcionários caem junto (store_status).
        public function setStoreStatus($store, $active){
            $sql = $this->connect->prepare("UPDATE users SET status = :s WHERE id = :id AND store_id IS NULL");
            $sql->execute([":s" => $active ? 1 : 0, ":id" => (int) $store]);
            return $sql->rowCount() > 0;
        }

        public function acceptTerms($userId, $version){
            $columns = array_column($this->connect->query("SHOW COLUMNS FROM users")->fetchAll(), "Field");
            if(!in_array("terms_accepted_at", $columns)){
                $this->connect->exec("ALTER TABLE users ADD `terms_accepted_at` datetime NULL DEFAULT NULL, ADD `terms_version` varchar(20) NOT NULL DEFAULT ''");
            }
            $sql = $this->connect->prepare("UPDATE users SET terms_accepted_at = NOW(), terms_version = :v WHERE id = :id");
            return $sql->execute([":v" => $version, ":id" => (int) $userId]);
        }

        // Cadastro público de uma loja nova (o dono)
        public function createOwner($name, $login, $email, $password){
            $columns = array_column($this->connect->query("SHOW COLUMNS FROM users")->fetchAll(), "Field");
            if(!in_array("terms_accepted_at", $columns)){
                $this->connect->exec("ALTER TABLE users ADD `terms_accepted_at` datetime NULL DEFAULT NULL, ADD `terms_version` varchar(20) NOT NULL DEFAULT ''");
                $columns[] = "terms_accepted_at";
            }

            $fields = ["name" => $name, "user" => $login, "email" => $email, "password" => password_hash($password, PASSWORD_DEFAULT), "status" => 1, "level" => 0, "role" => "dono",
                       "terms_accepted_at" => date("Y-m-d H:i:s"), "terms_version" => Legal::VERSION];
            if(in_array("created", $columns)) $fields["created"] = date("Y-m-d H:i:s");
            if(in_array("modified", $columns)) $fields["modified"] = date("Y-m-d H:i:s");

            $names = array_keys($fields);
            $sql = $this->connect->prepare("INSERT INTO users (`".implode("`, `", $names)."`) VALUES (:".implode(", :", $names).")");
            foreach($fields as $key => $value){
                $sql->bindValue(":".$key, $value);
            }
            return $sql->execute() ? (int) $this->connect->lastInsertId() : false;
        }
    }
