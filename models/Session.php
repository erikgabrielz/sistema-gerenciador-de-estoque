<?php

    class Session extends Model{

        private $table = "sessions";
        private $join_users = "users";

        public function getSession($token){
            $response = false;

            // Garante as colunas da equipe (store_id/role) antes da consulta, logo depois de atualizar o sistema
            new User();

            $sql = $this->connect->prepare("SELECT ".$this->table.".id, user_id, ip, ".$this->join_users.".name, ".$this->join_users.".email, ".$this->join_users.".user, ".$this->join_users.".level, ".$this->join_users.".status, ".$this->join_users.".store_id, ".$this->join_users.".role,
                (SELECT o.status FROM users o WHERE o.id = COALESCE(".$this->join_users.".store_id, ".$this->join_users.".id)) AS store_status FROM ".$this->table." INNER JOIN ".$this->join_users." ON user_id = ".$this->join_users.".id WHERE token = :token AND expire > NOW();");
            $sql->bindValue(":token", $token);

            $sql->execute();

            if($sql->rowCount() > 0){
                $response = $sql->fetch();
            }

            return $response;
        }



        public function add($user_id, $ip, $token, $expire_at){
            $response = false;

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." VALUES (default, :user_id, :ip, :token, default, :expire)");
            $sql->bindValue(":user_id", $user_id);
            $sql->bindValue(":ip", $ip);
            $sql->bindValue(":token", $token);
            $sql->bindValue(":expire", $expire_at);

            if($sql->execute()){
                $response = true;
            }

            return $response;
        }

        public function delete($token){
            $response = false;

            $sql = $this->connect->prepare("DELETE FROM ".$this->table." WHERE token = :token");
            $sql->bindParam(":token", $token);

            if($sql->execute()){
                $response = true;
            }

            return $response;
        }
    
        // Sessões ativas do usuário (Configurações > Minha conta)
        public function getByUser($user_id){
            $sql = $this->connect->prepare("SELECT id, ip, token, created, expire FROM ".$this->table." WHERE user_id = :user_id AND expire > NOW() ORDER BY created DESC");
            $sql->bindValue(":user_id", $user_id);
            $sql->execute();

            return $sql->fetchAll();
        }

        // Encerra todas as sessões do usuário (ex.: depois de redefinir a senha)
        public function deleteByUser($user_id){
            $sql = $this->connect->prepare("DELETE FROM ".$this->table." WHERE user_id = :user_id");
            $sql->bindValue(":user_id", $user_id);
            $sql->execute();

            return $sql->rowCount();
        }

        // Encerra todas as sessões do usuário, menos a atual
        public function deleteOthers($user_id, $token){
            $sql = $this->connect->prepare("DELETE FROM ".$this->table." WHERE user_id = :user_id AND token <> :token");
            $sql->bindValue(":user_id", $user_id);
            $sql->bindValue(":token", $token);
            $sql->execute();

            return $sql->rowCount();
        }
    }
