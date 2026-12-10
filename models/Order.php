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

            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `order_photos` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `order_id` int(11) NOT NULL,
                  `file` varchar(255) NOT NULL,
                  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  KEY `idx_photo_order` (`order_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");

            // Colunas adicionadas depois da primeira versão: cria em bancos antigos
            $columns = [
                "tracking_code" => "ADD `tracking_code` varchar(12) NOT NULL DEFAULT '' AFTER `id`, ADD KEY `idx_tracking_code` (`tracking_code`)",
                "deadline" => "ADD `deadline` date NULL DEFAULT NULL",
                "checklist" => "ADD `checklist` text NULL",
                "approval" => "ADD `approval` varchar(10) NOT NULL DEFAULT ''",
                "approval_at" => "ADD `approval_at` timestamp NULL DEFAULT NULL",
                "approval_ip" => "ADD `approval_ip` varchar(45) NOT NULL DEFAULT ''"
            ];

            foreach($columns as $name => $definition){
                $column = $this->connect->query("SHOW COLUMNS FROM `orders` LIKE '".$name."'");

                if($column->rowCount() == 0){
                    $this->connect->exec("ALTER TABLE `orders` ".$definition);
                }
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
                       ".$this->table.".deadline, ".$this->table.".approval, ".$this->table.".approval_at, ".$this->table.".user_created,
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
                   (SELECT GROUP_CONCAT(CONCAT(quantity, 'x ', description) SEPARATOR ', ') FROM order_parts WHERE order_parts.order_id = ".$this->table.".id) AS parts_list,
                   (SELECT COUNT(*) FROM order_photos WHERE order_photos.order_id = ".$this->table.".id) AS photos_count,
                   (".$this->table.".deadline IS NOT NULL AND ".$this->table.".deadline < CURDATE() AND ".$this->table.".status IN ('aguardando_aprovacao', 'aberta', 'em_andamento')) AS is_late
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

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." (tracking_code, client, product, imei, device_password, defect, service, price, notes, deadline, checklist, status, user_created) VALUES (:tracking_code, :client, :product, :imei, :device_password, :defect, :service, :price, :notes, :deadline, :checklist, :status, :user_created)");

            foreach($data as $key => $value){
                $sql->bindValue(":$key", $value);
            }

            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->bindValue(":tracking_code", $this->newTrackingCode());

            if($sql->execute()){
                $response = $this->connect->lastInsertId();
                $this->addHistory($response, $data['status']);
            }

            return $response;
        }

        public function save($data, $id){
            $response = false;

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET client=:client, product=:product, imei=:imei, device_password=:device_password, defect=:defect, service=:service, price=:price, notes=:notes, deadline=:deadline, checklist=:checklist WHERE id = :id AND user_created = :user_created");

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

            // Data de finalização: ao concluir/cancelar. Ao entregar, mantém a data em que ficou pronta.
            if($status == "entregue"){
                $finished = "COALESCE(finished_at, NOW())";
            }else{
                $finished = in_array($status, ["concluida", "cancelada"]) ? "NOW()" : "NULL";
            }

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

                    $orderPhoto = new OrderPhoto();
                    $orderPhoto->deleteByOrder($id);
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
                    AND status IN ('concluida', 'entregue')
                    AND finished_at BETWEEN :start AND :end
                ) AS concluded
            ");
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->bindValue(":start", $start);
            $sql->bindValue(":end", $end);
            $sql->execute();

            return $sql->fetch();
        }

        // Cliente aprova ou recusa o orçamento pela página de acompanhamento (só se estiver aguardando)
        public function answerBudget($code, $approved, $ip){
            $order = $this->getByTrackingCode($code);

            if(empty($order) || $order['status'] != "aguardando_aprovacao"){
                return false;
            }

            $status = $approved ? "aberta" : "cancelada";

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET status = :status, approval = :approval, approval_at = NOW(), approval_ip = :ip, finished_at = ".($approved ? "NULL" : "NOW()")." WHERE id = :id");
            $sql->bindValue(":status", $status);
            $sql->bindValue(":approval", $approved ? "aprovado" : "recusado");
            $sql->bindValue(":ip", mb_substr($ip, 0, 45));
            $sql->bindValue(":id", $order['id']);

            if($sql->execute()){
                $this->addHistory($order['id'], $approved ? "orcamento_aprovado" : "orcamento_recusado");
                return $approved ? "aprovado" : "recusado";
            }

            return false;
        }

        // Loja registra a aprovação que o cliente deu por telefone/pessoalmente
        public function approveManually($id){
            $sql = $this->connect->prepare("UPDATE ".$this->table." SET status = 'aberta', approval = 'aprovado', approval_at = NOW(), approval_ip = 'loja' WHERE id = :id AND user_created = :user_created AND status = 'aguardando_aprovacao'");
            $sql->bindValue(":id", $id);
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->execute();

            if($sql->rowCount() > 0){
                $this->addHistory($id, "orcamento_aprovado");
                return true;
            }

            return false;
        }

        // ---------- Painel ----------

        // Quantidade de O.S por status (abertas, prontas, atrasadas...)
        public function getDashboardCounts(){
            $sql = $this->connect->prepare("
                SELECT
                    SUM(status IN ('aberta', 'em_andamento')) AS in_progress,
                    SUM(status = 'aguardando_aprovacao') AS waiting,
                    SUM(status = 'concluida') AS ready,
                    SUM(status IN ('aguardando_aprovacao', 'aberta', 'em_andamento') AND deadline IS NOT NULL AND deadline < CURDATE()) AS late,
                    SUM(status IN ('aberta', 'em_andamento') AND deadline = CURDATE()) AS due_today
                FROM ".$this->table."
                WHERE user_created = :user_created
            ");
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->execute();

            return array_map("intval", $sql->fetch());
        }

        // Lista curta de O.S para o painel (prontas, atrasadas, aguardando aprovação)
        public function getDashboardList($type, $limit = 6){
            $conditions = [
                "ready" => "status = 'concluida'",
                "late" => "status IN ('aguardando_aprovacao', 'aberta', 'em_andamento') AND deadline IS NOT NULL AND deadline < CURDATE()",
                "waiting" => "status = 'aguardando_aprovacao'"
            ];
            $order = [
                "ready" => "finished_at ASC",
                "late" => "deadline ASC",
                "waiting" => "created_at ASC"
            ];

            $sql = $this->connect->prepare("
                SELECT ".$this->table.".id, ".$this->table.".status, ".$this->table.".price, ".$this->table.".deadline,
                       ".$this->table.".finished_at, ".$this->table.".created_at, clients.name, clients.phone, products.product AS model
                FROM ".$this->table."
                INNER JOIN clients ON ".$this->table.".client = clients.id
                INNER JOIN products ON ".$this->table.".product = products.id
                WHERE ".$this->table.".user_created = :user_created AND ".$conditions[$type]."
                ORDER BY ".$order[$type]."
                LIMIT ".(int) $limit
            );
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->execute();

            return $sql->fetchAll();
        }

        // Faturamento e lucro dos serviços nos últimos meses (para o gráfico)
        public function getMonthlyProfit($months = 6){
            $sql = $this->connect->prepare("
                SELECT DATE_FORMAT(finished_at, '%Y-%m') AS month,
                       COUNT(*) AS total_orders,
                       COALESCE(SUM(price), 0) AS total_price,
                       COALESCE(SUM(price - (SELECT COALESCE(SUM(cost * quantity), 0) FROM order_parts WHERE order_parts.order_id = ".$this->table.".id)), 0) AS total_profit
                FROM ".$this->table."
                WHERE user_created = :user_created
                AND status IN ('concluida', 'entregue')
                AND finished_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL ".((int) $months - 1)." MONTH)
                GROUP BY month
            ");
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->execute();

            $rows = [];
            foreach($sql->fetchAll() as $row){
                $rows[$row['month']] = $row;
            }

            // Preenche os meses sem serviço com zero
            $result = [];
            for($i = $months - 1; $i >= 0; $i--){
                $month = date("Y-m", strtotime(date("Y-m-01")." -".$i." month"));
                $result[$month] = isset($rows[$month]) ? $rows[$month] : ["month" => $month, "total_orders" => 0, "total_price" => 0, "total_profit" => 0];
            }

            return $result;
        }

        // Histórico de O.S de um cliente (modal do cliente)
        public function getByClient($client){
            $sql = $this->connect->prepare("
                SELECT ".$this->table.".id, ".$this->table.".status, ".$this->table.".price, ".$this->table.".service,
                       ".$this->table.".created_at, products.product AS model
                FROM ".$this->table."
                INNER JOIN products ON ".$this->table.".product = products.id
                WHERE ".$this->table.".client = :client AND ".$this->table.".user_created = :user_created
                ORDER BY ".$this->table.".id DESC
            ");
            $sql->bindValue(":client", $client);
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->execute();

            return $sql->fetchAll();
        }

        // Quantas O.S usam cada modelo de celular: [id => total]
        public function productUsageCounts(){
            $rows = $this->connect->query("SELECT product AS id, COUNT(*) AS total FROM ".$this->table." GROUP BY product")->fetchAll();

            return array_column($rows, "total", "id");
        }

        // Serviços finalizados no período, com custo e lucro (lista do Financeiro)
        public function getFinishedInPeriod($start, $end, $limit = 50){
            $sql = $this->connect->prepare("
                SELECT ".$this->table.".id, ".$this->table.".status, ".$this->table.".price, ".$this->table.".service, ".$this->table.".finished_at,
                       clients.name, products.product AS model,
                       (SELECT COALESCE(SUM(cost * quantity), 0) FROM order_parts WHERE order_parts.order_id = ".$this->table.".id) AS parts_cost
                FROM ".$this->table."
                INNER JOIN clients ON ".$this->table.".client = clients.id
                INNER JOIN products ON ".$this->table.".product = products.id
                WHERE ".$this->table.".user_created = :user_created
                AND ".$this->table.".status IN ('concluida', 'entregue')
                AND ".$this->table.".finished_at BETWEEN :start AND :end
                ORDER BY ".$this->table.".finished_at DESC
                LIMIT ".(int) $limit
            );
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->bindValue(":start", $start);
            $sql->bindValue(":end", $end);
            $sql->execute();

            return $sql->fetchAll();
        }
    }
