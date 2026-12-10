<?php

    class Client extends Model{

        private $table = "clients";
        private static $installed = false;

        // Colunas que o formulário pode gravar
        const FIELDS = ["name", "cpf", "email", "phone", "cep", "street", "number", "complement", "district", "uf", "city", "notes"];

        public function __construct(){
            parent::__construct();

            // Colunas adicionadas depois da primeira versão: cria em bancos antigos
            if(!self::$installed && !empty($this->connect)){
                $columns = [
                    "complement" => "ADD `complement` varchar(50) NOT NULL DEFAULT '' AFTER `number`",
                    "notes" => "ADD `notes` text NULL"
                ];

                foreach($columns as $name => $definition){
                    if($this->connect->query("SHOW COLUMNS FROM `".$this->table."` LIKE '".$name."'")->rowCount() == 0){
                        $this->connect->exec("ALTER TABLE `".$this->table."` ".$definition);
                    }
                }

                self::$installed = true;
            }
        }

        public function getClient($client = "", $user_id = ""){
            $response = false;

            $sql = "SELECT * FROM ".$this->table." WHERE user_created = :user_created";

            if(!empty($client)){
                $sql = $sql." AND id = :id";
            }

            $sql = $this->connect->prepare($sql." ORDER BY name");
            $sql->bindValue(":user_created", $user_id);

            if(!empty($client)){
                $sql->bindValue(":id", (int) $client);
            }

            $sql->execute();

            if($sql->rowCount() > 0){
                $response = $sql->fetchAll();
            }

            return $response;
        }

        // Retorna o id do cliente novo
        public function addClient($data){
            $response = false;

            $data = array_intersect_key($data, array_flip(self::FIELDS));
            $columns = array_keys($data);

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." (`".implode("`, `", $columns)."`, `user_created`) VALUES (:".implode(", :", $columns).", :user_created)");

            foreach($data as $item => $value){
                $sql->bindValue(":$item", $value);
            }

            $sql->bindValue(":user_created", $_SESSION['id']);

            if($sql->execute()){
                $response = $this->connect->lastInsertId();
            }

            return $response;
        }

        // Atualiza só as colunas conhecidas que vieram em $data
        public function save($data, $id){
            $data = array_intersect_key($data, array_flip(self::FIELDS));

            if(empty($data)){
                return false;
            }

            $set = implode(", ", array_map(function($column){ return "`".$column."` = :".$column; }, array_keys($data)));

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET ".$set." WHERE id = :id AND user_created = :user_created");

            foreach($data as $key => $value){
                $sql->bindValue(":".$key, $value);
            }

            $sql->bindValue(":id", $id);
            $sql->bindValue(":user_created", $_SESSION['id']);

            return $sql->execute();
        }

        public function delete($id){
            $response = false;

            $sql = $this->connect->prepare("SELECT id FROM ".$this->table." WHERE id = :id AND user_created = ".(int) $_SESSION['id']);
            $sql->bindParam(":id", $id);
            $sql->execute();

            if($sql->rowCount() > 0){
                $sql = $this->connect->prepare("DELETE FROM ".$this->table." WHERE id = :id");
                $sql->bindParam(":id", $id);

                if($sql->execute()){
                    $response = true;
                }
            }

            return $response;
        }

        public function consultCPF($cpf){
            $response = false;

            // Só entre os clientes da loja (outra loja pode ter o mesmo cliente)
            $sql = $this->connect->prepare("SELECT cpf from ".$this->table." WHERE cpf = :cpf AND user_created = ".(int) $_SESSION['id']);
            $sql->bindParam(":cpf", $cpf);

            $sql->execute();

            if($sql->rowCount() > 0){
                $response = true;
            }

            return $response;
        }

        // Procura cliente com o mesmo CPF ou telefone (aviso de duplicado no cadastro)
        public function findDuplicate($field, $value, $ignore_id = 0){
            if(!in_array($field, ["cpf", "phone"]) || trim($value) === ""){
                return false;
            }

            // Compara só os números (ignora pontos, traços e parênteses)
            $digits = preg_replace("/\D/", "", $value);
            if(strlen($digits) < 8){
                return false;
            }

            $sql = $this->connect->prepare("
                SELECT id, name, phone, cpf FROM ".$this->table."
                WHERE user_created = :user_created AND id <> :id
                AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`".$field."`, '.', ''), '-', ''), '/', ''), '(', ''), ')', ''), ' ', '') = :digits
                LIMIT 1
            ");
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->bindValue(":id", (int) $ignore_id);
            $sql->bindValue(":digits", $digits);
            $sql->execute();

            return $sql->fetch();
        }
    }
