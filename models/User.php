<?php

    class User extends Model{
        private static $installed = false;

        const MAX_ATTEMPTS_LOGIN = 5;   // erros seguidos por usuário em 15 minutos
        const MAX_ATTEMPTS_IP = 15;     // erros por IP em 15 minutos

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                // Usuário com mais de 4 letras (login também pelo e-mail)
                $column = $this->connect->query("SHOW COLUMNS FROM users LIKE 'user'")->fetch();
                if($column && stripos($column['Type'], "varchar(4)") !== false){
                    $this->connect->exec("ALTER TABLE users MODIFY `user` varchar(30) NOT NULL");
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
    }
