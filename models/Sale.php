<?php

    class Sale extends Model{
        private $table = "sales";
        private static $installed = false;

        // Vendas novas guardam qual item do estoque saiu (e de qual O.S), para os relatórios
        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                $columns = array_column($this->connect->query("SHOW COLUMNS FROM ".$this->table)->fetchAll(), "Field");

                if(!in_array("stock_id", $columns)){
                    $this->connect->exec("ALTER TABLE ".$this->table." ADD `stock_id` int(11) NULL DEFAULT NULL, ADD KEY `stock_id` (`stock_id`)");
                }

                if(!in_array("order_id", $columns)){
                    $this->connect->exec("ALTER TABLE ".$this->table." ADD `order_id` int(11) NULL DEFAULT NULL");
                }

                // Vendas do PDV: o dinheiro entra pelos pagamentos da venda, não por aqui
                if(!in_array("pos_sale_id", $columns)){
                    $this->connect->exec("ALTER TABLE ".$this->table." ADD `pos_sale_id` int(11) NULL DEFAULT NULL, ADD KEY `pos_sale_id` (`pos_sale_id`)");
                }

                self::$installed = true;
            }
        }

        public function getSale($start, $end){
            $response = false;

            $sql = $this->connect->prepare(
                "SELECT COUNT(*) AS total_sales, COALESCE(SUM(price), 0) as total_price
                 FROM ".$this->table." 
                 WHERE user_sale = :user_sale 
                 AND sale_date BETWEEN :start AND :end"
            );

            $sql->bindValue(":user_sale", $_SESSION["id"]);
            $sql->bindValue(":start", $start);
            $sql->bindValue(":end", $end);

            $sql->execute();

            if($sql->rowCount() > 0){
                $response = $sql->fetch();
            }

            return $response;
        }

        public function add($price, $stock_id = null, $order_id = null){
            $response = false;

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." (price, user_sale, stock_id, order_id) VALUES (:price, :user_sale, :stock_id, :order_id)");
            $sql->bindValue(":price", $price);
            $sql->bindValue(":user_sale", $_SESSION['id']);
            $sql->bindValue(":stock_id", $stock_id);
            $sql->bindValue(":order_id", $order_id);

            if($sql->execute()){
                $response = true;
            }

            return $response;
        }
    }
