<?php

    class User extends Model{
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
