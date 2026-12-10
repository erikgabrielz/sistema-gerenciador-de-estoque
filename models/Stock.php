<?php

    class Stock extends Model{

        private $table = "stock";

        public function getStock($id = "", $user_id = ""){

            $response = false;
            $sql = "
            SELECT ".$this->table.".id, brands.brand, categories.category, products.product, types.type, extras.extra, suppliers.supplier, price, quantity
            FROM ".$this->table."
            INNER JOIN brands on stock.brand = brands.id
            INNER JOIN categories on stock.category = categories.id
            INNER JOIN products on stock.product = products.id
            INNER JOIN types on stock.type = types.id
            INNER JOIN extras on stock.extra = extras.id
            INNER JOIN suppliers on stock.supplier = suppliers.id
            ";

            $where = [];

            if(!empty($id)){
                $where[] = $this->table.".id = ".(int) $id;
            }

            // Sempre da loja logada (ou da informada)
            if(empty($user_id)){
                $user_id = isset($_SESSION['id']) ? $_SESSION['id'] : 0;
            }
            $where[] = $this->table.".user_created = ".(int) $user_id;

            if(count($where) > 0){
                $sql = $sql." WHERE ".implode(" AND ", $where);
            }

            $sql = $this->connect->prepare($sql);
            $sql->execute();

            if($sql->rowCount() > 0){
                $response = $sql->fetchAll();
            }else{
                $response = false;
            }

            return $response;
        }

        public function getstatistics(){
            $response = false;

            $sql = $this->connect->prepare("SELECT SUM(quantity) as total_quantity, SUM(price * quantity) AS total_price  FROM ".$this->table." WHERE user_created = :user_created");
            $sql->bindValue(":user_created", $_SESSION["id"]);
            $sql->execute();
            
            if($sql->rowCount() > 0){
                $response = $sql->fetch();
            }

            return $response;
        }

        public function add($data){
            $response = false;

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." VALUES (default, :brand, :category, :product, :supplier, :type, :extra, :price, :quantity, :user_created)");

            foreach($data as $key => $value){
                $key = ":".strtolower($key);
                if($key == ":price"){
                    $value = ((int) preg_replace("/\D/", "", $value)) / 100;
                }

                $sql->bindValue($key, $value);
            }

            $sql->bindValue(":user_created", $_SESSION['id']);

            if($sql->execute()){
                $response = true;
            }

            return $response;
        }

        public function save($data){
            $response = false;

            $id = $data['id'];
            array_shift($data);

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET brand=:brand, category=:category, product=:product, supplier=:supplier, type=:type, extra=:extra, price=:price, quantity=:quantity WHERE id = :id AND user_created = ".(int) $_SESSION['id']);

            foreach($data as $key => $value){
                $key = ":".strtolower($key);
                if($key == ":price"){
                    $value = ((int) preg_replace("/\D/", "", $value)) / 100;
                }

                $sql->bindValue($key, $value);
            }

            $sql->bindParam(":id", $id);

            if($sql->execute()){
                $response = true;
            }

            return $response;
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

        public function sell($id){
            $response = false;

            // Só dá baixa se ainda houver quantidade disponível
            $sql = $this->connect->prepare("UPDATE ".$this->table." SET `quantity` = `quantity` - 1 WHERE `id` = :id AND `quantity` > 0 AND user_created = ".(int) $_SESSION['id']);
            $sql->bindParam(":id", $id);
            $sql->execute();

            if($sql->rowCount() > 0){
                $sql = $this->connect->prepare("SELECT price FROM ".$this->table." WHERE id = :id");
                $sql->bindParam(":id", $id);
                $sql->execute();
                $price = $sql->fetch();

                $sale = new Sale();
                $response = $sale->add($price["price"], (int) $id);
            }

            return $response;
        }

        // Quantos itens do estoque usam um valor de uma tabela auxiliar (marca, categoria...)
        public function countBy($column, $id){
            if(!in_array($column, STOCK_COLUMNS)){
                return 0;
            }

            $sql = $this->connect->prepare("SELECT COUNT(*) AS total FROM ".$this->table." WHERE `".$column."` = :id");
            $sql->bindValue(":id", $id);
            $sql->execute();

            return (int) $sql->fetch()["total"];
        }

        // Quantos itens do estoque usam cada valor de uma coluna: [id => total]
        public function usageCounts($column){
            if(!in_array($column, STOCK_COLUMNS)){
                return [];
            }

            $rows = $this->connect->query("SELECT `".$column."` AS id, COUNT(*) AS total FROM ".$this->table." GROUP BY `".$column."`")->fetchAll();

            return array_column($rows, "total", "id");
        }

        // Linha do estoque com os ids (marca, categoria...) em vez dos nomes: usado na edição
        public function getRawById($id){
            $sql = $this->connect->prepare("SELECT * FROM ".$this->table." WHERE id = :id AND user_created = :user");
            $sql->bindValue(":id", (int) $id);
            $sql->bindValue(":user", isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0);
            $sql->execute();

            return $sql->fetch();
        }
    }
