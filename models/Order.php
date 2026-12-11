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

            new Payment(); // tabela de pagamentos (usada nas consultas da O.S)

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

            // Assinatura eletrônica do cliente na via da O.S
            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `order_signatures` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `order_id` int(11) NOT NULL,
                  `image` mediumtext NOT NULL,
                  `name` varchar(150) NOT NULL,
                  `document` varchar(20) NOT NULL DEFAULT '',
                  `ip` varchar(45) NOT NULL DEFAULT '',
                  `agent` varchar(255) NOT NULL DEFAULT '',
                  `hash` char(64) NOT NULL,
                  `created` timestamp NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `idx_signature_order` (`order_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");

            // Colunas adicionadas depois da primeira versão: cria em bancos antigos
            $columns = [
                "tracking_code" => "ADD `tracking_code` varchar(12) NOT NULL DEFAULT '' AFTER `id`, ADD KEY `idx_tracking_code` (`tracking_code`)",
                "deadline" => "ADD `deadline` date NULL DEFAULT NULL",
                "checklist" => "ADD `checklist` text NULL",
                "approval" => "ADD `approval` varchar(10) NOT NULL DEFAULT ''",
                "approval_at" => "ADD `approval_at` timestamp NULL DEFAULT NULL",
                "approval_ip" => "ADD `approval_ip` varchar(45) NOT NULL DEFAULT ''",

                // Garantia: data de entrega, garantia até, e nos retornos a O.S original + resultado da análise
                "delivered_at" => "ADD `delivered_at` timestamp NULL DEFAULT NULL",
                "warranty_until" => "ADD `warranty_until` date NULL DEFAULT NULL",
                "warranty_of" => "ADD `warranty_of` int(11) NULL DEFAULT NULL, ADD KEY `idx_warranty_of` (`warranty_of`)",
                "warranty_result" => "ADD `warranty_result` varchar(10) NOT NULL DEFAULT ''",
                "warranty_note" => "ADD `warranty_note` varchar(255) NOT NULL DEFAULT ''",

                // Equipe: técnico responsável e quem abriu a O.S
                "technician" => "ADD `technician` int(11) NULL DEFAULT NULL, ADD KEY `idx_order_technician` (`technician`)",
                "created_by" => "ADD `created_by` int(11) NULL DEFAULT NULL",

                // Pagamentos: O.S antigas (0) entram no caixa pelo valor na entrega; as novas (1) pelos pagamentos registrados
                "payment_tracked" => "ADD `payment_tracked` tinyint(1) NOT NULL DEFAULT 0"
            ];

            foreach($columns as $name => $definition){
                $column = $this->connect->query("SHOW COLUMNS FROM `orders` LIKE '".$name."'");

                if($column->rowCount() == 0){
                    $this->connect->exec("ALTER TABLE `orders` ".$definition);

                    if($name == "payment_tracked"){
                        $this->connect->exec("ALTER TABLE `orders` ALTER `payment_tracked` SET DEFAULT 1");
                    }

                    // Antes da equipe existir, quem fazia tudo era o dono da loja
                    if($name == "created_by"){
                        $this->connect->exec("UPDATE `orders` SET technician = user_created, created_by = user_created WHERE technician IS NULL");
                    }

                    // O.S já entregues antes da garantia existir: usa a data do histórico e o prazo configurado
                    if($name == "warranty_until"){
                        $this->connect->exec("
                            UPDATE `orders` o SET
                                o.delivered_at = COALESCE((SELECT MAX(h.created_at) FROM order_history h WHERE h.order_id = o.id AND h.status = 'entregue'), o.finished_at)
                            WHERE o.status = 'entregue' AND o.delivered_at IS NULL
                        ");
                        $this->connect->exec("
                            UPDATE `orders` o SET
                                o.warranty_until = DATE_ADD(DATE(o.delivered_at), INTERVAL COALESCE((SELECT CAST(s.value AS UNSIGNED) FROM settings s WHERE s.user_id = o.user_created AND s.name = 'warranty_days'), ".(int) Setting::DEFAULTS['warranty_days'].") DAY)
                            WHERE o.status = 'entregue' AND o.delivered_at IS NOT NULL AND o.warranty_until IS NULL
                        ");
                    }
                }
            }

            // Assinatura do técnico na O.S (depois da assinatura do cliente)
            if($this->connect->query("SHOW COLUMNS FROM `order_signatures` LIKE 'tech_user_id'")->rowCount() == 0){
                $this->connect->exec("ALTER TABLE `order_signatures` ADD `tech_user_id` int(11) NULL DEFAULT NULL, ADD `tech_name` varchar(150) NOT NULL DEFAULT '', ADD `tech_image` mediumtext NULL, ADD `tech_signed_at` datetime NULL DEFAULT NULL, ADD `tech_ip` varchar(45) NOT NULL DEFAULT '', ADD `tech_hash` char(64) NULL DEFAULT NULL");
            }

            // Peças do estoque de uma empresa parceira: de quem é o estoque e por qual parceria
            foreach(["partner_store" => "ADD `partner_store` int(11) NULL DEFAULT NULL, ADD KEY `idx_part_partner` (`partner_store`)", "partnership_id" => "ADD `partnership_id` int(11) NULL DEFAULT NULL"] as $name => $definition){
                if($this->connect->query("SHOW COLUMNS FROM `order_parts` LIKE '".$name."'")->rowCount() == 0){
                    $this->connect->exec("ALTER TABLE `order_parts` ".$definition);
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
                       ".$this->table.".delivered_at, ".$this->table.".warranty_until, ".$this->table.".warranty_of, ".$this->table.".warranty_result, ".$this->table.".warranty_note,
                       clients.name, products.product AS model,
                       (SELECT GROUP_CONCAT(CONCAT(quantity, 'x ', description) SEPARATOR ', ') FROM order_parts WHERE order_parts.order_id = ".$this->table.".id) AS parts_list
                FROM ".$this->table."
                INNER JOIN clients ON ".$this->table.".client = clients.id
                LEFT JOIN products ON ".$this->table.".product = products.id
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
                   (SELECT COUNT(*) FROM ".$this->table." r WHERE r.warranty_of = ".$this->table.".id) AS returns_count,
                   (SELECT s.created FROM order_signatures s WHERE s.order_id = ".$this->table.".id) AS signed_at,
                   (SELECT t.name FROM users t WHERE t.id = ".$this->table.".technician) AS technician_name,
                   (SELECT COALESCE(SUM(pay.amount), 0) FROM payments pay WHERE pay.source = 'os' AND pay.source_id = ".$this->table.".id AND pay.canceled_at IS NULL) AS paid,
                   (".$this->table.".warranty_until IS NOT NULL AND ".$this->table.".warranty_until >= CURDATE()) AS in_warranty,
                   (".$this->table.".deadline IS NOT NULL AND ".$this->table.".deadline < CURDATE() AND ".$this->table.".status IN ('aguardando_aprovacao', 'aberta', 'em_andamento')) AS is_late
            FROM ".$this->table."
            INNER JOIN clients ON ".$this->table.".client = clients.id
            LEFT JOIN products ON ".$this->table.".product = products.id
            WHERE ".$this->table.".user_created = :user_created
            ";

            // Filiais: lista = filial atual; O.S pelo número = qualquer filial que a pessoa acessa
            if(isset($_SESSION['id']) && (int) $user_id === (int) $_SESSION['id'] && !empty($_SESSION['user-logged'])){
                $sql .= " AND ".(empty($id) ? Branch::sqlCurrent($this->table.".branch_id") : Branch::sqlIn($this->table.".branch_id"));
            }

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

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." (tracking_code, client, product, imei, device_password, defect, service, price, notes, deadline, checklist, technician, status, user_created, created_by, branch_id) VALUES (:tracking_code, :client, :product, :imei, :device_password, :defect, :service, :price, :notes, :deadline, :checklist, :technician, :status, :user_created, :created_by, :branch_id)");

            foreach($data as $key => $value){
                $sql->bindValue(":$key", $value);
            }

            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->bindValue(":created_by", Access::userId());
            $sql->bindValue(":branch_id", Branch::current());
            $sql->bindValue(":tracking_code", $this->newTrackingCode());

            if($sql->execute()){
                $response = $this->connect->lastInsertId();
                $this->addHistory($response, $data['status']);
            }

            return $response;
        }

        public function save($data, $id){
            $response = false;

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET client=:client, product=:product, imei=:imei, device_password=:device_password, defect=:defect, service=:service, price=:price, notes=:notes, deadline=:deadline, checklist=:checklist, technician=:technician WHERE id = :id AND user_created = :user_created");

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

            // Ao entregar, começa a garantia (prazo de Configurações > Ordens de serviço)
            $warranty = "";
            if($status == "entregue"){
                $days = (int) Setting::get("warranty_days");
                $warranty = ", delivered_at = NOW(), warranty_until = ".($days > 0 ? "DATE_ADD(CURDATE(), INTERVAL ".$days." DAY)" : "NULL");
            }

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET status = :status, finished_at = ".$finished.$warranty." WHERE id = :id AND user_created = :user_created");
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

                    $sql = $this->connect->prepare("DELETE FROM order_signatures WHERE order_id = :id");
                    $sql->bindParam(":id", $id);
                    $sql->execute();

                    $orderPhoto = new OrderPhoto();
                    $orderPhoto->deleteByOrder($id);
                }
            }

            return $response;
        }

        public function countByClient($client){
            $sql = $this->connect->prepare("SELECT COUNT(*) AS total FROM ".$this->table." WHERE client = :client AND user_created = ".(int) $_SESSION['id']);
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
                    WHERE user_created = :user_created AND ".Branch::reportSql("branch_id")."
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
                WHERE user_created = :user_created AND ".Branch::sqlCurrent("branch_id")."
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
                LEFT JOIN products ON ".$this->table.".product = products.id
                WHERE ".$this->table.".user_created = :user_created AND ".Branch::sqlCurrent($this->table.".branch_id")." AND ".$conditions[$type]."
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
                WHERE user_created = :user_created AND ".Branch::sqlCurrent("branch_id")."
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
                LEFT JOIN products ON ".$this->table.".product = products.id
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
                LEFT JOIN products ON ".$this->table.".product = products.id
                WHERE ".$this->table.".user_created = :user_created AND ".Branch::reportSql($this->table.".branch_id")."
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

        // ---------- Assinatura do cliente ----------

        public function getSignature($order_id){
            $sql = $this->connect->prepare("SELECT * FROM order_signatures WHERE order_id = :id");
            $sql->bindValue(":id", $order_id);
            $sql->execute();

            return $sql->fetch();
        }

        // "Impressão digital" do que o cliente assinou: se algo importante mudar depois, o hash não bate
        public static function signatureHash($order, $parts){
            $content = [
                $order['id'], $order['tracking_code'], $order['name'], $order['cpf'], $order['model'], $order['imei'],
                trim($order['defect']), trim($order['service']), number_format((float) $order['price'], 2, ".", ""),
                (string) $order['deadline'], (string) $order['checklist'],
                implode("|", array_map(function($part){ return $part['quantity']."x".$part['description']; }, $parts))
            ];

            return hash("sha256", implode("\n", $content));
        }

        public function saveSignature($order_id, $image, $name, $document, $ip, $agent, $hash){
            $sql = $this->connect->prepare("
                INSERT INTO order_signatures (order_id, image, name, document, ip, agent, hash)
                VALUES (:order_id, :image, :name, :document, :ip, :agent, :hash)
            ");
            $sql->bindValue(":order_id", $order_id);
            $sql->bindValue(":image", $image);
            $sql->bindValue(":name", mb_substr($name, 0, 150));
            $sql->bindValue(":document", mb_substr($document, 0, 20));
            $sql->bindValue(":ip", mb_substr($ip, 0, 45));
            $sql->bindValue(":agent", mb_substr($agent, 0, 255));
            $sql->bindValue(":hash", $hash);

            try{
                $saved = $sql->execute();
            }catch(PDOException $error){
                return false; // já assinada
            }

            if($saved){
                $this->addHistory($order_id, "assinada");
            }

            return $saved;
        }

        // Técnico assina a O.S com a assinatura cadastrada dele (só depois do cliente)
        public function saveTechSignature($order_id, $userId, $name, $image, $ip, $hash){
            $sql = $this->connect->prepare("
                UPDATE order_signatures s INNER JOIN ".$this->table." o ON o.id = s.order_id
                SET s.tech_user_id = :u, s.tech_name = :n, s.tech_image = :i, s.tech_signed_at = NOW(), s.tech_ip = :ip, s.tech_hash = :h
                WHERE s.order_id = :id AND o.user_created = :store AND s.tech_user_id IS NULL
            ");
            $sql->execute([":u" => (int) $userId, ":n" => mb_substr($name, 0, 150), ":i" => $image, ":ip" => mb_substr($ip, 0, 45), ":h" => $hash, ":id" => (int) $order_id, ":store" => (int) $_SESSION['id']]);
            if($sql->rowCount() > 0){
                $this->addHistory($order_id, "assinada_tecnico");
                return true;
            }
            return false;
        }

        // Usado quando o cliente aprova um novo orçamento assinando de novo
        public function deleteSignatureOf($order_id){
            $sql = $this->connect->prepare("DELETE FROM order_signatures WHERE order_id = :id");
            $sql->execute([":id" => (int) $order_id]);
            return $sql->rowCount() > 0;
        }

        // A loja apaga a assinatura (ex.: O.S mudou e o cliente vai assinar de novo)
        public function deleteSignature($order_id){
            $sql = $this->connect->prepare("
                DELETE s FROM order_signatures s INNER JOIN ".$this->table." o ON o.id = s.order_id
                WHERE s.order_id = :id AND o.user_created = :user
            ");
            $sql->bindValue(":id", $order_id);
            $sql->bindValue(":user", $_SESSION['id']);
            $sql->execute();

            return $sql->rowCount() > 0;
        }

        // Valor mudou depois de aprovado: volta para "Aguardando aprovação" para o cliente aprovar de novo
        public function requestNewBudget($id){
            $sql = $this->connect->prepare("
                UPDATE ".$this->table." SET status = 'aguardando_aprovacao', approval = '', approval_at = NULL, approval_ip = ''
                WHERE id = :id AND user_created = :user AND status IN ('aberta', 'em_andamento')
            ");
            $sql->bindValue(":id", $id);
            $sql->bindValue(":user", $_SESSION['id']);
            $sql->execute();

            if($sql->rowCount() > 0){
                $this->addHistory($id, "orcamento_reenviado");
                return true;
            }

            return false;
        }

        // ---------- Garantia ----------

        // Motivos comuns para a garantia não cobrir o retorno
        const WARRANTY_DENY_REASONS = [
            "queda" => "Queda ou impacto",
            "liquido" => "Contato com líquido",
            "violado" => "Aparelho aberto/violado por terceiros",
            "outro_defeito" => "Defeito diferente do serviço feito",
            "vencida" => "Garantia vencida",
            "outro" => "Outro motivo"
        ];

        // Situação da garantia de uma O.S entregue (para o modal de retorno)
        public function warrantyInfo($id, $user_id){
            $sql = $this->connect->prepare("
                SELECT o.id, o.status, o.service, o.defect, o.price, o.imei, o.delivered_at, o.warranty_until, o.warranty_of,
                       o.client, o.product, c.name, c.phone, p.product AS model,
                       DATEDIFF(o.warranty_until, CURDATE()) AS days_left,
                       (SELECT r.id FROM ".$this->table." r WHERE r.warranty_of = o.id AND r.status NOT IN ('entregue', 'cancelada') ORDER BY r.id DESC LIMIT 1) AS open_return
                FROM ".$this->table." o
                INNER JOIN clients c ON c.id = o.client
                LEFT JOIN products p ON p.id = o.product
                WHERE o.id = :id AND o.user_created = :user
            ");
            $sql->bindValue(":id", $id);
            $sql->bindValue(":user", $user_id);
            $sql->execute();
            $order = $sql->fetch();

            if(!$order){
                return false;
            }

            $order['valid'] = $order['warranty_until'] !== null && (int) $order['days_left'] >= 0;
            $order['returns'] = $this->warrantyReturns($id);

            return $order;
        }

        // Retornos já registrados de uma O.S
        public function warrantyReturns($id){
            $sql = $this->connect->prepare("SELECT id, status, defect, warranty_result, warranty_note, created_at FROM ".$this->table." WHERE warranty_of = :id ORDER BY id");
            $sql->bindValue(":id", $id);
            $sql->execute();

            return $sql->fetchAll();
        }

        // O.S entregues de um cliente que ainda estão na garantia (ou venceram há pouco), para o aviso na nova O.S
        public function warrantiesByClient($client, $user_id, $expiredDays = 30){
            $sql = $this->connect->prepare("
                SELECT o.id, o.service, o.delivered_at, o.warranty_until, p.product AS model,
                       DATEDIFF(o.warranty_until, CURDATE()) AS days_left
                FROM ".$this->table." o
                LEFT JOIN products p ON p.id = o.product
                WHERE o.client = :client AND o.user_created = :user AND o.status = 'entregue'
                AND o.warranty_until IS NOT NULL AND o.warranty_until >= DATE_SUB(CURDATE(), INTERVAL ".(int) $expiredDays." DAY)
                ORDER BY o.warranty_until DESC
                LIMIT 5
            ");
            $sql->bindValue(":client", $client);
            $sql->bindValue(":user", $user_id);
            $sql->execute();

            return $sql->fetchAll();
        }

        // Abre a O.S de retorno: mesmo cliente e aparelho, sem cobrança enquanto estiver em análise
        public function createWarrantyReturn($original, $reason, $deadline){
            $valid = $original['valid'];

            $sql = $this->connect->prepare("
                INSERT INTO ".$this->table." (tracking_code, client, product, imei, device_password, defect, service, price, notes, deadline, checklist, status, user_created, warranty_of, warranty_result, warranty_note, technician, created_by, branch_id)
                SELECT :tracking_code, client, product, imei, device_password, :defect, :service, 0, :notes, :deadline, '', 'aberta', user_created, id, :result, :note, technician, :created_by, branch_id
                FROM ".$this->table." WHERE id = :id AND user_created = :user
            ");
            $sql->bindValue(":tracking_code", $this->newTrackingCode());
            $sql->bindValue(":defect", $reason);
            $sql->bindValue(":service", ($valid ? "Retorno em garantia" : "Retorno fora da garantia")." da O.S #".$original['id'].": ".$original['service']);
            $sql->bindValue(":notes", "Serviço original: ".$original['service']." (entregue em ".date("d/m/Y", strtotime($original['delivered_at'])).")");
            $sql->bindValue(":deadline", $deadline);
            $sql->bindValue(":result", $valid ? "analise" : "negada");
            $sql->bindValue(":note", $valid ? "" : self::WARRANTY_DENY_REASONS['vencida'].($original['warranty_until'] ? " em ".date("d/m/Y", strtotime($original['warranty_until'])) : ""));
            $sql->bindValue(":id", $original['id']);
            $sql->bindValue(":user", $_SESSION['id']);
            $sql->bindValue(":created_by", Access::userId());

            if(!$sql->execute()){
                return false;
            }

            $id = $this->connect->lastInsertId();
            $this->addHistory($id, "aberta");

            return $id;
        }

        // Resultado da análise do retorno: coberta (sem cobrança) ou negada (vira serviço normal)
        public function setWarrantyResult($id, $result, $note){
            $sql = $this->connect->prepare("
                UPDATE ".$this->table." SET warranty_result = :result, warranty_note = :note".($result == "coberta" ? ", price = 0" : "")."
                WHERE id = :id AND user_created = :user AND warranty_of IS NOT NULL AND status NOT IN ('concluida', 'entregue', 'cancelada')
            ");
            $sql->bindValue(":result", $result);
            $sql->bindValue(":note", mb_substr($note, 0, 255));
            $sql->bindValue(":id", $id);
            $sql->bindValue(":user", $_SESSION['id']);
            $sql->execute();

            if($sql->rowCount() > 0){
                $this->addHistory($id, "garantia_".$result);
                return true;
            }

            return false;
        }

        // Quanto falta receber (O.S antigas, sem controle de pagamento, contam como quitadas na entrega)
        public static function balance($order){
            if((int) $order['payment_tracked'] === 0 && $order['status'] == "entregue"){
                return 0.0;
            }
            return max(0, round((float) $order['price'] - (float) $order['paid'], 2));
        }

        public function setPaymentTracked($id){
            $sql = $this->connect->prepare("UPDATE ".$this->table." SET payment_tracked = 1 WHERE id = :id AND user_created = :store");
            $sql->execute([":id" => (int) $id, ":store" => (int) $_SESSION['id']]);
        }
    }
