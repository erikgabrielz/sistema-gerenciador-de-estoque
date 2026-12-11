<?php

    // Filiais: cada loja (empresa) tem a matriz e, com o módulo Filiais, outras unidades.
    // Clientes e cadastros são da empresa; O.S, estoque, caixa, PDV e compras são de cada filial.
    class Branch extends Model{

        private static $installed = false;
        private static $listCache = [];

        // Tabelas que ganham a coluna branch_id => coluna da loja (para preencher com a matriz)
        const TABLES = [
            "orders" => "user_created",
            "stock" => "user_created",
            "pos_sales" => "store_id",
            "payments" => "store_id",
            "cash_sessions" => "store_id",
            "cash_entries" => null,          // lançamento manual: vazio = da empresa (geral)
            "stock_purchases" => "store_id",
            "stock_movements" => "store_id"
        ];

        public function __construct(){
            parent::__construct();
            if(!self::$installed && !empty($this->connect)){
                self::$installed = true;
                $this->install();
            }
        }

        private function install(){
            // Garante as tabelas que recebem a coluna
            new Order(); new Stock(); new PosSale(); new CashSession(); new StockPurchase(); new StockMovement();

            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `branches` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `store_id` int(11) NOT NULL,
                  `name` varchar(80) NOT NULL,
                  `document` varchar(30) NOT NULL DEFAULT '',
                  `phone` varchar(30) NOT NULL DEFAULT '',
                  `address` varchar(200) NOT NULL DEFAULT '',
                  `is_main` tinyint(1) NOT NULL DEFAULT 0,
                  `active` tinyint(1) NOT NULL DEFAULT 1,
                  `created` timestamp NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  KEY `idx_branch_store` (`store_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
            // Funcionário sem linha aqui = acessa todas as filiais
            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `user_branches` (
                  `user_id` int(11) NOT NULL,
                  `branch_id` int(11) NOT NULL,
                  PRIMARY KEY (`user_id`, `branch_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `stock_transfers` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `store_id` int(11) NOT NULL,
                  `from_branch` int(11) NOT NULL,
                  `to_branch` int(11) NOT NULL,
                  `notes` varchar(200) NOT NULL DEFAULT '',
                  `user_id` int(11) NOT NULL,
                  `created` timestamp NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  KEY `idx_transfer_store` (`store_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `stock_transfer_items` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `transfer_id` int(11) NOT NULL,
                  `from_stock` int(11) NOT NULL,
                  `to_stock` int(11) NOT NULL,
                  `description` varchar(200) NOT NULL,
                  `quantity` int(11) NOT NULL,
                  PRIMARY KEY (`id`),
                  KEY `idx_transfer_items` (`transfer_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");

            $added = false;
            foreach(array_keys(self::TABLES) as $table){
                $column = $this->connect->query("SHOW COLUMNS FROM `".$table."` LIKE 'branch_id'");
                if($column->rowCount() == 0){
                    $this->connect->exec("ALTER TABLE `".$table."` ADD `branch_id` int(11) NULL DEFAULT NULL, ADD KEY `idx_".$table."_branch` (`branch_id`)");
                    $added = true;
                }
            }

            // Toda loja que já existe ganha a matriz e os dados vão para ela
            if($added){
                foreach($this->connect->query("SELECT id FROM users WHERE store_id IS NULL")->fetchAll(PDO::FETCH_COLUMN) as $store){
                    $this->ensureMain((int) $store);
                }
            }
        }

        // Cria a matriz (se faltar) e coloca nela tudo que ainda não tem filial
        public function ensureMain($store){
            $sql = $this->connect->prepare("SELECT id FROM branches WHERE store_id = :s AND is_main = 1 LIMIT 1");
            $sql->execute([":s" => (int) $store]);
            $main = $sql->fetchColumn();

            if(!$main){
                $name = Setting::get("store_name", $store);
                $insert = $this->connect->prepare("INSERT INTO branches (store_id, name, phone, address, document, is_main) VALUES (:s, :n, :p, :a, :d, 1)");
                $insert->execute([":s" => (int) $store, ":n" => "Matriz", ":p" => (string) Setting::get("store_phone", $store), ":a" => (string) Setting::get("store_address", $store), ":d" => (string) Setting::get("store_document", $store)]);
                $main = (int) $this->connect->lastInsertId();
            }

            foreach(self::TABLES as $table => $storeColumn){
                if($storeColumn === null) continue;
                $this->connect->prepare("UPDATE `".$table."` SET branch_id = :b WHERE ".$storeColumn." = :s AND branch_id IS NULL")->execute([":b" => (int) $main, ":s" => (int) $store]);
            }
            unset(self::$listCache[(int) $store]);
            return (int) $main;
        }

        // ---------- Consultas ----------

        public function forStore($store, $onlyActive = false){
            $key = (int) $store;
            if(!isset(self::$listCache[$key])){
                $sql = $this->connect->prepare("SELECT * FROM branches WHERE store_id = :s ORDER BY is_main DESC, name");
                $sql->execute([":s" => $key]);
                self::$listCache[$key] = $sql->fetchAll();
            }
            return $onlyActive ? array_values(array_filter(self::$listCache[$key], function($b){ return (int) $b['active'] === 1; })) : self::$listCache[$key];
        }

        public function get($id){
            foreach($this->forStore($_SESSION['id']) as $branch){
                if((int) $branch['id'] === (int) $id) return $branch;
            }
            return false;
        }

        public function save($id, $data){
            if($id){
                $sql = $this->connect->prepare("UPDATE branches SET name = :n, document = :d, phone = :p, address = :a WHERE id = :id AND store_id = :s");
                $sql->execute([":n" => $data['name'], ":d" => $data['document'], ":p" => $data['phone'], ":a" => $data['address'], ":id" => (int) $id, ":s" => (int) $_SESSION['id']]);
            }else{
                $sql = $this->connect->prepare("INSERT INTO branches (store_id, name, document, phone, address) VALUES (:s, :n, :d, :p, :a)");
                $sql->execute([":s" => (int) $_SESSION['id'], ":n" => $data['name'], ":d" => $data['document'], ":p" => $data['phone'], ":a" => $data['address']]);
                $id = (int) $this->connect->lastInsertId();
            }
            unset(self::$listCache[(int) $_SESSION['id']]);
            return $id;
        }

        public function setActive($id, $active){
            $sql = $this->connect->prepare("UPDATE branches SET active = :a WHERE id = :id AND store_id = :s AND is_main = 0");
            $sql->execute([":a" => $active ? 1 : 0, ":id" => (int) $id, ":s" => (int) $_SESSION['id']]);
            unset(self::$listCache[(int) $_SESSION['id']]);
            return $sql->rowCount() > 0;
        }

        public function extraCount($store){
            return max(0, count($this->forStore($store, true)) - 1);
        }

        public function userBranches($userId){
            $sql = $this->connect->prepare("SELECT branch_id FROM user_branches WHERE user_id = :u");
            $sql->execute([":u" => (int) $userId]);
            return array_map("intval", $sql->fetchAll(PDO::FETCH_COLUMN));
        }

        public function setUserBranches($userId, $ids){
            $this->connect->prepare("DELETE FROM user_branches WHERE user_id = :u")->execute([":u" => (int) $userId]);
            $insert = $this->connect->prepare("INSERT INTO user_branches (user_id, branch_id) VALUES (:u, :b)");
            foreach(array_unique(array_map("intval", $ids)) as $id){
                $insert->execute([":u" => (int) $userId, ":b" => $id]);
            }
        }

        // Resumo por filial (tela de filiais)
        public function stats($store){
            $sql = $this->connect->prepare("
                SELECT b.id,
                       (SELECT COUNT(*) FROM orders o WHERE o.branch_id = b.id AND o.status IN ('aguardando_aprovacao', 'aberta', 'em_andamento', 'concluida')) AS open_orders,
                       (SELECT COALESCE(SUM(quantity), 0) FROM stock s WHERE s.branch_id = b.id AND s.quantity > 0) AS units,
                       (SELECT COALESCE(SUM(price * quantity), 0) FROM stock s WHERE s.branch_id = b.id AND s.quantity > 0) AS stock_value,
                       (SELECT COALESCE(SUM(amount), 0) FROM payments p WHERE p.branch_id = b.id AND p.canceled_at IS NULL AND p.paid_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS month_in,
                       (SELECT COUNT(*) FROM cash_sessions cs WHERE cs.branch_id = b.id AND cs.closed_at IS NULL) AS cash_open
                FROM branches b WHERE b.store_id = :s
            ");
            $sql->execute([":s" => (int) $store]);
            $result = [];
            foreach($sql->fetchAll() as $row) $result[(int) $row['id']] = $row;
            return $result;
        }

        // ---------- Filial do usuário logado ----------

        // Filiais que a pessoa logada pode usar (sem o módulo Filiais: só a matriz)
        public static function accessible(){
            static $cache = null;
            if($cache !== null) return $cache;

            $model = new Branch();
            $store = (int) ($_SESSION['id'] ?? 0);
            if($store <= 0) return $cache = [];

            $all = $model->forStore($store, true);
            if(empty($all)){
                $model->ensureMain($store);
                $all = $model->forStore($store, true);
            }

            if(!Module::has("filiais")){
                $all = array_values(array_filter($all, function($b){ return (int) $b['is_main'] === 1; }));
            }

            $ids = array_map(function($b){ return (int) $b['id']; }, $all);
            if(Access::role() !== "dono"){
                $mine = $model->userBranches(Access::userId());
                if(!empty($mine)){
                    $ids = array_values(array_intersect($ids, $mine));
                }
            }
            return $cache = array_values(array_filter($all, function($b) use ($ids){ return in_array((int) $b['id'], $ids); }));
        }

        public static function accessibleIds(){
            return array_map(function($b){ return (int) $b['id']; }, self::accessible());
        }

        // Filial em que a pessoa está trabalhando agora (fica na sessão; troca pelo menu do topo)
        public static function current(){
            $ids = self::accessibleIds();
            if(empty($ids)){
                return 0;
            }
            if(!isset($_SESSION['branch_id']) || !in_array((int) $_SESSION['branch_id'], $ids)){
                $_SESSION['branch_id'] = $ids[0];
            }
            return (int) $_SESSION['branch_id'];
        }

        public static function currentData(){
            $id = self::current();
            foreach(self::accessible() as $b){
                if((int) $b['id'] === $id) return $b;
            }
            return null;
        }

        // Pedaço de SQL seguro (só números): "o.branch_id IN (1,2)" / "o.branch_id = 3"
        public static function sqlIn($column){
            $ids = self::accessibleIds();
            return empty($ids) ? "1 = 0" : $column." IN (".implode(",", $ids).")";
        }

        public static function sqlCurrent($column){
            return $column." = ".(int) self::current();
        }

        public static function canUse($id){
            return in_array((int) $id, self::accessibleIds());
        }

        public static function multiple(){
            return count(self::accessible()) > 1;
        }

        // Filtro dos relatórios/financeiro: ?filial=ID ou "todas" (só quem acessa mais de uma)
        // A escolha fica na sessão, então vale ao trocar de período ou de relatório
        public static function reportFilter(){
            $ids = self::accessibleIds();
            if(count($ids) <= 1) return null;
            if(isset($_GET['filial'])){
                $_SESSION['report_branch'] = $_GET['filial'] === "todas" ? "all" : (int) $_GET['filial'];
            }
            $choice = $_SESSION['report_branch'] ?? "all";
            return $choice !== "all" && in_array((int) $choice, $ids) ? (int) $choice : "all";
        }

        // Filtro do financeiro/relatórios em SQL (filial escolhida ou todas as permitidas)
        public static function reportSql($column){
            $filter = self::reportFilter();
            return is_int($filter) ? $column." = ".$filter : self::sqlIn($column);
        }

        public static function name($id){
            foreach((new Branch())->forStore($_SESSION['id'] ?? 0) as $b){
                if((int) $b['id'] === (int) $id) return $b['name'];
            }
            return "";
        }

        // ---------- Transferência de peças entre filiais ----------

        // $items: [[stock_id (da filial atual), quantity]]. Cria o item na filial destino se ainda não existir.
        public function transfer($to, $items, $notes = ""){
            $store = (int) $_SESSION['id'];
            $from = self::current();
            if((int) $to === $from || !self::canUse($to)){
                return "Escolha outra filial de destino.";
            }

            $read = $this->connect->prepare("SELECT * FROM stock WHERE id = :id AND user_created = :s AND branch_id = :b FOR UPDATE");
            $match = $this->connect->prepare("SELECT id FROM stock WHERE user_created = :s AND branch_id = :b AND brand = :brand AND category = :category AND product = :product AND type = :type AND extra = :extra AND supplier = :supplier LIMIT 1");
            $take = $this->connect->prepare("UPDATE stock SET quantity = quantity - :q WHERE id = :id AND quantity >= :q2");
            $give = $this->connect->prepare("UPDATE stock SET quantity = quantity + :q WHERE id = :id");
            $create = $this->connect->prepare("INSERT INTO stock (brand, category, product, supplier, type, extra, price, quantity, user_created, branch_id, sale_price, min_quantity) VALUES (:brand, :category, :product, :supplier, :type, :extra, :price, 0, :s, :b, :sale, :min)");
            $desc = $this->connect->prepare("SELECT TRIM(CONCAT(c.category, ' ', p.product, ' ', br.brand)) FROM stock s INNER JOIN categories c ON c.id = s.category INNER JOIN products p ON p.id = s.product INNER JOIN brands br ON br.id = s.brand WHERE s.id = :id");

            try{
                $this->connect->beginTransaction();
                $this->connect->prepare("INSERT INTO stock_transfers (store_id, from_branch, to_branch, notes, user_id) VALUES (:s, :f, :t, :n, :u)")
                    ->execute([":s" => $store, ":f" => $from, ":t" => (int) $to, ":n" => mb_substr($notes, 0, 200), ":u" => Access::userId()]);
                $transfer = (int) $this->connect->lastInsertId();
                $insertItem = $this->connect->prepare("INSERT INTO stock_transfer_items (transfer_id, from_stock, to_stock, description, quantity) VALUES (:t, :f, :to, :d, :q)");
                $moves = [];

                foreach($items as $item){
                    $read->execute([":id" => (int) $item['stock_id'], ":s" => $store, ":b" => $from]);
                    $row = $read->fetch();
                    if(!$row){ $this->connect->rollBack(); return "Item inválido para esta filial."; }

                    $take->execute([":q" => (int) $item['quantity'], ":q2" => (int) $item['quantity'], ":id" => (int) $row['id']]);
                    $desc->execute([":id" => (int) $row['id']]);
                    $name = (string) $desc->fetchColumn();
                    if($take->rowCount() == 0){ $this->connect->rollBack(); return "Não tem ".$item['quantity']." de \"".$name."\" nesta filial."; }

                    $match->execute([":s" => $store, ":b" => (int) $to, ":brand" => $row['brand'], ":category" => $row['category'], ":product" => $row['product'], ":type" => $row['type'], ":extra" => $row['extra'], ":supplier" => $row['supplier']]);
                    $target = $match->fetchColumn();
                    if(!$target){
                        $create->execute([":brand" => $row['brand'], ":category" => $row['category'], ":product" => $row['product'], ":supplier" => $row['supplier'], ":type" => $row['type'], ":extra" => $row['extra'],
                            ":price" => $row['price'], ":s" => $store, ":b" => (int) $to, ":sale" => $row['sale_price'], ":min" => $row['min_quantity']]);
                        $target = (int) $this->connect->lastInsertId();
                    }
                    $give->execute([":q" => (int) $item['quantity'], ":id" => (int) $target]);
                    $insertItem->execute([":t" => $transfer, ":f" => (int) $row['id'], ":to" => (int) $target, ":d" => $name, ":q" => (int) $item['quantity']]);
                    $moves[] = [(int) $row['id'], (int) $target, (int) $item['quantity'], (float) $row['price']];
                }
                $this->connect->commit();
            }catch(Exception $error){
                if($this->connect->inTransaction()) $this->connect->rollBack();
                error_log("Transfer: ".$error->getMessage());
                return "Não foi possível transferir.";
            }

            $toName = self::name($to); $fromName = self::name($from);
            foreach($moves as $m){
                StockMovement::log($m[0], "transferencia_saida", -$m[2], "Transf. #".$transfer, "Para ".$toName, $m[3]);
                StockMovement::log($m[1], "transferencia_entrada", $m[2], "Transf. #".$transfer, "De ".$fromName, $m[3]);
            }
            return $transfer;
        }

        public function transfers($limit = 30){
            $sql = $this->connect->prepare("
                SELECT t.*, bf.name AS from_name, bt.name AS to_name, u.name AS user_name,
                       (SELECT SUM(quantity) FROM stock_transfer_items i WHERE i.transfer_id = t.id) AS units,
                       (SELECT GROUP_CONCAT(CONCAT(quantity, 'x ', description) SEPARATOR ', ') FROM stock_transfer_items i WHERE i.transfer_id = t.id) AS items
                FROM stock_transfers t
                LEFT JOIN branches bf ON bf.id = t.from_branch LEFT JOIN branches bt ON bt.id = t.to_branch LEFT JOIN users u ON u.id = t.user_id
                WHERE t.store_id = :s AND (".self::sqlIn("t.from_branch")." OR ".self::sqlIn("t.to_branch").")
                ORDER BY t.id DESC LIMIT ".(int) $limit
            );
            $sql->execute([":s" => (int) $_SESSION['id']]);
            return $sql->fetchAll();
        }

        // Dados da loja para documentos (O.S impressa, via do cliente, recibo): usa os da filial quando houver
        public static function documentStore($store, $branchId){
            if(empty($branchId) || !empty($store['_branch'])) return $store;
            $store['_branch'] = true;
            try{
                $model = new Branch();
                $sql = $model->connect->prepare("SELECT b.*, (SELECT COUNT(*) FROM branches x WHERE x.store_id = b.store_id AND x.active = 1) AS total FROM branches b WHERE b.id = :id");
                $sql->execute([":id" => (int) $branchId]);
                $b = $sql->fetch();
            }catch(Throwable $e){
                return $store;
            }
            if(!$b || (int) $b['total'] <= 1) return $store;
            $store['store_name'] = $store['store_name'].((int) $b['is_main'] ? "" : " · ".$b['name']);
            if($b['document'] !== "") $store['store_document'] = $b['document'];
            if($b['address'] !== "") $store['store_address'] = $b['address'];
            if($b['phone'] !== ""){ $store['store_phone'] = $b['phone']; $store['store_whatsapp'] = $b['phone']; }
            return $store;
        }
    }
