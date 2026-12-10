<?php
    class Supplier extends Model{

        private $table = "suppliers";
        private $col = "supplier";

        public function getSupplier($id = ""){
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

        public function add($supplier){
            $response = false;

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." VALUES (default, :supplier)");
            $sql->bindValue(":supplier", $supplier);

            // Retorna o id novo (a tela de cadastros usa para mostrar o item sem recarregar)
            if($sql->execute()){
                $response = $this->connect->lastInsertId();
            }

            return $response;
        }

        public function update($value, $id){
            $response = false;

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET `supplier` = :supplier WHERE id = :id");
            $sql->bindParam(":id", $id);
            $sql->bindParam(":supplier", $value);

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