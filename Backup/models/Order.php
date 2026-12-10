<?php

    class Order extends Model{

        private $table = "orders";
        private static $installed = false;

        public function __construct(){
            parent::__construct();
            $this->install();
        }

        // Cria as tabelas da O.S se ainda não existirem (dispensa importar SQL manualmente)
        private function install(){
            if(self::$installed || empty($this->connect)){
                return;
            }

            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `orders` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `client` int(11) NOT NULL,
                  `product` int(11) NOT NULL,
                  `imei` varchar(20) NOT NULL DEFAULT '',
                  `device_password` varchar(30) NOT NULL DEFAULT '',
                  `defect` text NOT NULL,
                  `service` text NOT NULL,
                  `price` double NOT NULL DEFAULT 0,
                  `notes` text DEFAULT NULL,
                  `status` varchar(20) NOT NULL DEFAULT 'aberta',
                  `user_created` int(11) NOT NULL,
                  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                  `finished_at` timestamp NULL DEFAULT NULL,
                  PRIMARY KEY (`id`),
                  KEY `idx_order_client` (`client`),
                  KEY `idx_order_user` (`user_created`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");

            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `order_parts` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `order_id` int(11) NOT NULL,
                  `stock_id` int(11) NOT NULL,
                  `description` varchar(255) NOT NULL,
                  `quantity` int(11) NOT NULL DEFAULT 1,
                  `cost` double NOT NULL DEFAULT 0,
                  PRIMARY KEY (`id`),
                  KEY `idx_part_order` (`order_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");

            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `order_history` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `order_id` int(11) NOT NULL,
                  `status` varchar(20) NOT NULL,
                  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  KEY `idx_history_order` (`order_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");

            // Código público de acompanhamento (adicionado depois; cria a coluna em bancos antigos)
            $column = $this->connect->query("SHOW COLUMNS FROM `orders` LIKE 'tracking_code'");

            if($column->rowCount() == 0){
                $this->connect->exec("ALTER TABLE `orders` ADD `tracking_code` varchar(12) NOT NULL DEFAULT '' AFTER `id`, ADD KEY `idx_tracking_code` (`tracking_code`)");
            }

            // O.S antigas sem código ganham um
            $pending = $this->connect->query("SELECT id FROM `orders` WHERE tracking_code = ''")->fetchAll();
            $update = $this->connect->prepare("UPDATE `orders` SET tracking_code = :code WHERE id = :id");

            foreach($pending as $row){
                $update->bindValue(":code", $this->newTrackingCode());
                $update->bindValue(":id", $row['id']);
                $update->execute();
            }

            self::$installed = true;
        }

        // Código de 8 caracteres sem letras/números parecidos (0/O, 1/I/L), fácil de digitar
        private function newTrackingCode(){
            $alphabet = "ABCDEFGHJKMNPQRSTUVWXYZ23456789";

            do{
                $code = "";
                for($i = 0; $i < 8; $i++){
                    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }

                $sql = $this->connect->prepare("SELECT id FROM `orders` WHERE tracking_code = :code");
                $sql->bindValue(":code", $code);
                $sql->execute();
            }while($sql->rowCount() > 0);

            return $code;
        }

        public function addHistory($order_id, $status){
            $sql = $this->connect->prepare("INSERT INTO order_history (order_id, status) VALUES (:order_id, :status)");
            $sql->bindValue(":order_id", $order_id);
            $sql->bindValue(":status", $status);

            return $sql->execute();
        }

        public function getHistory($order_id){
            $sql = $this->connect->prepare("SELECT status, created_at FROM order_history WHERE order_id = :order_id ORDER BY id");
            $sql->bindValue(":order_id", $order_id);
            $sql->execute();

            return $sql->fetchAll();
        }

        // Busca pública (página de acompanhamento): só os dados que o cliente pode ver
        public function getByTrackingCode($code){
            $sql = $this->connect->prepare("
                SELECT ".$this->table.".id, ".$this->table.".tracking_code, ".$this->table.".status, ".$this->table.".defect,
                       ".$this->table.".service, ".$this->table.".price, ".$this->table.".created_at, ".$this->table.".finished_at,
                       clients.name, products.product AS model,
                       (SELECT GROUP_CONCAT(CONCAT(quantity, 'x ', description) SEPARATOR ', ') FROM order_parts WHERE order_parts.order_id = ".$this->table.".id) AS parts_list
                FROM ".$this->table."
                INNER JOIN clients ON ".$this->table.".client = clients.id
                INNER JOIN products ON ".$this->table.".product = products.id
                WHERE ".$this->table.".tracking_code = :code
            ");
            $sql->bindValue(":code", strtoupper($code));
            $sql->execute();

            return $sql->fetch();
        }

        public function getOrder($id = "", $user_id = ""){
            $response = false;

            $sql = "
            SELECT ".$this->table.".*, clients.name, clients.cpf, clients.phone, clients.email,
                   clients.street, clients.number, clients.district, clients.city, clients.uf, clients.cep,
                   products.product AS model,
                   (SELECT COALESCE(SUM(cost * quantity), 0) FROM order_parts WHERE order_parts.order_id = ".$this->table.".id) AS parts_cost,
                   (SELECT GROUP_CONCAT(CONCAT(quantity, 'x ', description) SEPARATOR ', ') FROM order_parts WHERE order_parts.order_id = ".$this->table.".id) AS parts_list
            FROM ".$this->table."
            INNER JOIN clients ON ".$this->table.".client = clients.id
            INNER JOIN products ON ".$this->table.".product = products.id
            WHERE ".$this->table.".user_created = :user_created
            ";

            if(!empty($id)){
                $sql = $sql." AND ".$this->table.".id = :id";
            }

            $sql = $sql." ORDER BY ".$this->table.".id DESC";

            $sql = $this->connect->prepare($sql);
            $sql->bindValue(":user_created", $user_id);

            if(!empty($id)){
                $sql->bindValue(":id", $id);
            }

            $sql->execute();

            if($sql->rowCount() > 0){
                $response = $sql->fetchAll();
            }

            return $response;
        }

        public function add($data){
            $response = false;

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." (tracking_code, client, product, imei, device_password, defect, service, price, notes, user_created) VALUES (:tracking_code, :client, :product, :imei, :device_password, :defect, :service, :price, :notes, :user_created)");

            foreach($data as $key => $value){
                $sql->bindValue(":$key", $value);
            }

            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->bindValue(":tracking_code", $this->newTrackingCode());

            if($sql->execute()){
                $response = $this->connect->lastInsertId();
                $this->addHistory($response, "aberta");
            }

            return $response;
        }

        public function save($data, $id){
            $response = false;

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET client=:client, product=:product, imei=:imei, device_password=:device_password, defect=:defect, service=:service, price=:price, notes=:notes WHERE id = :id AND user_created = :user_created");

            foreach($data as $key => $value){
                $sql->bindValue(":$key", $value);
            }

            $sql->bindValue(":id", $id);
            $sql->bindValue(":user_created", $_SESSION['id']);

            if($sql->execute()){
                $response = true;
            }

            return $response;
        }

        public function updateStatus($id, $status){
            $response = false;

            $finished = in_array($status, ["concluida", "cancelada"]) ? "NOW()" : "NULL";

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET status = :status, finished_at = ".$finished." WHERE id = :id AND user_created = :user_created");
            $sql->bindValue(":status", $status);
            $sql->bindValue(":id", $id);
            $sql->bindValue(":user_created", $_SESSION['id']);

            if($sql->execute()){
                $response = true;
                $this->addHistory($id, $status);
            }

            return $response;
        }

        public function delete($id){
            $response = false;

            $sql = $this->connect->prepare("SELECT id FROM ".$this->table." WHERE id = :id AND user_created = :user_created");
            $sql->bindParam(":id", $id);
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->execute();

            if($sql->rowCount() > 0){
                $sql = $this->connect->prepare("DELETE FROM ".$this->table." WHERE id = :id");
                $sql->bindParam(":id", $id);

                if($sql->execute()){
                    $response = true;

                    $sql = $this->connect->prepare("DELETE FROM order_parts WHERE order_id = :id");
                    $sql->bindParam(":id", $id);
                    $sql->execute();

                    $sql = $this->connect->prepare("DELETE FROM order_history WHERE order_id = :id");
                    $sql->bindParam(":id", $id);
                    $sql->execute();
                }
            }

            return $response;
        }

        public function countByClient($client){
            $sql = $this->connect->prepare("SELECT COUNT(*) AS total FROM ".$this->table." WHERE client = :client");
            $sql->bindValue(":client", $client);
            $sql->execute();

            return (int) $sql->fetch()["total"];
        }

        public function countByProduct($product){
            $sql = $this->connect->prepare("SELECT COUNT(*) AS total FROM ".$this->table." WHERE product = :product");
            $sql->bindValue(":product", $product);
            $sql->execute();

            return (int) $sql->fetch()["total"];
        }

        // Serviços concluídos no período: quantidade, faturamento, custo das peças e lucro
        public function getProfit($start, $end){
            $sql = $this->connect->prepare("
                SELECT COUNT(*) AS total_orders,
                       COALESCE(SUM(price), 0) AS total_price,
                       COALESCE(SUM(parts_cost), 0) AS total_cost,
                       COALESCE(SUM(price - parts_cost), 0) AS total_profit
                FROM (
                    SELECT ".$this->table.".price,
                           (SELECT COALESCE(SUM(cost * quantity), 0) FROM order_parts WHERE order_parts.order_id = ".$this->table.".id) AS parts_cost
                    FROM ".$this->table."
                    WHERE user_created = :user_created
                    AND status = 'concluida'
                    AND finished_at BETWEEN :start AND :end
                ) AS concluded
            ");
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->bindValue(":start", $start);
            $sql->bindValue(":end", $end);
            $sql->execute();

            return $sql->fetch();
        }
    }
