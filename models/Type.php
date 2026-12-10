<?php

    class Type extends Model{

        private $table = "types";
        private $col = "type";

        public function getType($id = ""){
            $response = false;

            $sql = "SELECT * FROM ".$this->table;

            if(!empty($id)){
                $sql = $sql." WHERE id = :id";
            }

            $sql = $sql." ORDER BY ".$this->col;
            $sql = $this->connect->prepare($sql);

            if(!empty($id)){
                $sql->bindValue(":id", $id);
            }

            $sql->execute();

            if($sql->rowCount() > 0){
                $response = $sql->fetchAll();
            }

            return $response;
        }

        public function add($type){
            $response = false;

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." VALUES (default, :type)");
            $sql->bindValue(":type", $type);

            // Retorna o id novo (a tela de cadastros usa para mostrar o item sem recarregar)
            if($sql->execute()){
                $response = $this->connect->lastInsertId();
            }

            return $response;
        }

        public function update($value, $id){
            $response = false;

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET `type` = :type WHERE id = :id");
            $sql->bindParam(":id", $id);
            $sql->bindParam(":type", $value);

            if($sql->execute()){
                $response = true;
            }

            return $response;
        }

        public function delete($id){
            $response = false;

            $sql = $this->connect->prepare("SELECT id FROM ".$this->table." WHERE id = :id");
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
    }