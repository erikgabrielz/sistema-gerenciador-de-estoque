<?php

    // Cadastros auxiliares (marca, categoria, adicionais, modelo, tipo, fornecedor) em modo SaaS:
    // - catálogo padrão (owner NULL): todas as lojas usam, só o administrador do sistema altera;
    // - itens da loja (owner = id da loja): só aquela loja vê e altera.
    // Cada loja pode ocultar itens do catálogo que não usa e sugerir correções.
    abstract class Catalog extends Model{

        protected $table;
        protected $col;
        private static $installed = [];

        // Tabelas de cadastro => coluna com o nome
        const TABLES = [
            "brands" => "brand", "categories" => "category", "extras" => "extra",
            "products" => "product", "types" => "type", "suppliers" => "supplier"
        ];

        // Classe (TABLES do config) => tabela
        const CLASSES = [
            "Brand" => "brands", "Category" => "categories", "Extra" => "extras",
            "Product" => "products", "Type" => "types", "Supplier" => "suppliers"
        ];

        public function __construct(){
            parent::__construct();

            if(!empty($this->connect) && empty(self::$installed[$this->table])){
                $this->install();
                self::$installed[$this->table] = true;
            }
        }

        private function install(){
            $columns = array_column($this->connect->query("SHOW COLUMNS FROM `".$this->table."`")->fetchAll(), "Field");

            if(!in_array("owner", $columns)){
                $this->connect->exec("ALTER TABLE `".$this->table."` ADD `owner` int(11) NULL DEFAULT NULL, ADD `active` tinyint(1) NOT NULL DEFAULT 1, ADD KEY `idx_owner` (`owner`)");

                // Nomes gravados com acentuação quebrada ("CÃ¢mera" => "Câmera")
                $rows = $this->connect->query("SELECT id, `".$this->col."` AS name FROM `".$this->table."` WHERE `".$this->col."` LIKE '%Ã%' OR `".$this->col."` LIKE '%Â%'")->fetchAll();
                $fix = $this->connect->prepare("UPDATE `".$this->table."` SET `".$this->col."` = :name WHERE id = :id");

                foreach($rows as $row){
                    $fixed = mb_convert_encoding($row['name'], "ISO-8859-1", "UTF-8");

                    if($fixed !== $row['name'] && mb_check_encoding($fixed, "UTF-8")){
                        $fix->bindValue(":name", $fixed);
                        $fix->bindValue(":id", $row['id']);
                        $fix->execute();
                    }
                }
            }

            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `catalog_hidden` (
                  `user_id` int(11) NOT NULL,
                  `table_name` varchar(20) NOT NULL,
                  `item_id` int(11) NOT NULL,
                  PRIMARY KEY (`user_id`, `table_name`, `item_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");

            $this->connect->exec("
                CREATE TABLE IF NOT EXISTS `catalog_suggestions` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `table_name` varchar(20) NOT NULL,
                  `item_id` int(11) NOT NULL,
                  `suggestion` varchar(150) NOT NULL,
                  `status` varchar(10) NOT NULL DEFAULT 'pendente',
                  `created` timestamp NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  KEY `idx_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
        }

        protected function user(){
            return isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0;
        }

        public static function isAdmin(){
            return isset($_SESSION['level']) && (int) $_SESSION['level'] === 1;
        }

        // Texto comparável: sem acento, minúsculo, só letras e números ("iPhone 15 Pro" = "iphone15pro")
        public static function normalize($value){
            $value = mb_strtolower(trim((string) $value), "UTF-8");
            $value = strtr($value, [
                "á" => "a", "à" => "a", "â" => "a", "ã" => "a", "ä" => "a", "é" => "e", "ê" => "e", "è" => "e", "ë" => "e",
                "í" => "i", "î" => "i", "ì" => "i", "ï" => "i", "ó" => "o", "ô" => "o", "õ" => "o", "ò" => "o", "ö" => "o",
                "ú" => "u", "û" => "u", "ù" => "u", "ü" => "u", "ç" => "c", "ñ" => "n"
            ]);

            return preg_replace("/[^a-z0-9]/", "", $value);
        }

        // ---------- Leitura ----------

        // Itens que a loja vê nos formulários: catálogo (menos os ocultos) + os dela, só ativos.
        // $id: um item específico (mesmo desativado/oculto, para mostrar dados antigos)
        public function visible($id = ""){
            $params = [":user" => $this->user(), ":user2" => $this->user()];

            if($id !== "" && $id !== null){
                $sql = "SELECT * FROM `".$this->table."` WHERE id = :id AND (owner IS NULL OR owner = :user)";
                unset($params[":user2"]);
                $params[":id"] = (int) $id;
            }else{
                $sql = "
                    SELECT t.* FROM `".$this->table."` t
                    WHERE t.active = 1 AND (t.owner IS NULL OR t.owner = :user)
                    AND NOT EXISTS (SELECT 1 FROM catalog_hidden h WHERE h.user_id = :user2 AND h.table_name = '".$this->table."' AND h.item_id = t.id)
                    ORDER BY t.`".$this->col."`
                ";
            }

            $query = $this->connect->prepare($sql);
            foreach($params as $key => $value){
                $query->bindValue($key, $value);
            }
            $query->execute();
            $rows = $query->fetchAll();

            return empty($rows) ? false : $rows;
        }

        // A loja pode usar este item? (evita gravar item de outra loja no estoque/O.S)
        public function canUse($id){
            $query = $this->connect->prepare("SELECT 1 FROM `".$this->table."` WHERE id = :id AND (owner IS NULL OR owner = :user)");
            $query->bindValue(":id", (int) $id);
            $query->bindValue(":user", $this->user());
            $query->execute();

            return (bool) $query->fetchColumn();
        }

        public function find($id){
            $query = $this->connect->prepare("SELECT * FROM `".$this->table."` WHERE id = :id");
            $query->bindValue(":id", (int) $id);
            $query->execute();

            return $query->fetch();
        }

        // Tela de cadastros da loja: catálogo (com marcação de oculto) + itens próprios
        public function forStore(){
            $query = $this->connect->prepare("
                SELECT t.id, t.`".$this->col."` AS value, t.owner,
                       EXISTS (SELECT 1 FROM catalog_hidden h WHERE h.user_id = :user AND h.table_name = '".$this->table."' AND h.item_id = t.id) AS hidden
                FROM `".$this->table."` t
                WHERE t.active = 1 AND (t.owner IS NULL OR t.owner = :user2)
                ORDER BY t.owner IS NULL, t.`".$this->col."`
            ");
            $query->bindValue(":user", $this->user());
            $query->bindValue(":user2", $this->user());
            $query->execute();

            return $query->fetchAll();
        }

        // Item parecido que a loja já enxerga (catálogo ou dela), inclusive se ela ocultou
        public function findSimilar($value, $ignoreId = 0){
            $target = self::normalize($value);

            $query = $this->connect->prepare("SELECT id, `".$this->col."` AS value, owner FROM `".$this->table."` WHERE active = 1 AND (owner IS NULL OR owner = :user) AND id <> :ignore");
            $query->bindValue(":user", $this->user());
            $query->bindValue(":ignore", (int) $ignoreId);
            $query->execute();

            foreach($query->fetchAll() as $row){
                if(self::normalize($row['value']) === $target){
                    return $row;
                }
            }

            return false;
        }

        // ---------- Escrita da loja ----------

        // Item novo da loja (ou do catálogo, se $global e for o administrador)
        public function add($value, $global = false){
            $query = $this->connect->prepare("INSERT INTO `".$this->table."` (`".$this->col."`, owner) VALUES (:value, :owner)");
            $query->bindValue(":value", $value);
            $query->bindValue(":owner", $global && self::isAdmin() ? null : $this->user(), $global && self::isAdmin() ? PDO::PARAM_NULL : PDO::PARAM_INT);

            return $query->execute() ? $this->connect->lastInsertId() : false;
        }

        // Renomeia: a loja só os dela; o administrador também os do catálogo
        public function update($value, $id){
            $query = $this->connect->prepare("
                UPDATE `".$this->table."` SET `".$this->col."` = :value
                WHERE id = :id AND (owner = :user".(self::isAdmin() ? " OR owner IS NULL" : "").")
            ");
            $query->bindValue(":value", $value);
            $query->bindValue(":id", (int) $id);
            $query->bindValue(":user", $this->user());
            $query->execute();

            return $query->rowCount() > 0 || $this->ownsOrAdmin($id);
        }

        // Apaga um item da loja (quem chama confere se está em uso)
        public function delete($id){
            $query = $this->connect->prepare("DELETE FROM `".$this->table."` WHERE id = :id AND owner = :user");
            $query->bindValue(":id", (int) $id);
            $query->bindValue(":user", $this->user());
            $query->execute();

            return $query->rowCount() > 0;
        }

        public function ownsOrAdmin($id){
            $item = $this->find($id);
            return $item && ((int) $item['owner'] === $this->user() || ($item['owner'] === null && self::isAdmin()));
        }

        public function isGlobal($id){
            $item = $this->find($id);
            return $item && $item['owner'] === null;
        }

        // Oculta / mostra um item do catálogo só para esta loja
        public function setHidden($id, $hidden){
            if(!$this->isGlobal($id)){
                return false;
            }

            if($hidden){
                $query = $this->connect->prepare("INSERT IGNORE INTO catalog_hidden (user_id, table_name, item_id) VALUES (:user, :table, :id)");
            }else{
                $query = $this->connect->prepare("DELETE FROM catalog_hidden WHERE user_id = :user AND table_name = :table AND item_id = :id");
            }

            $query->bindValue(":user", $this->user());
            $query->bindValue(":table", $this->table);
            $query->bindValue(":id", (int) $id);

            return $query->execute();
        }

        public function suggest($id, $suggestion){
            if(!$this->isGlobal($id)){
                return false;
            }

            $query = $this->connect->prepare("INSERT INTO catalog_suggestions (user_id, table_name, item_id, suggestion) VALUES (:user, :table, :id, :suggestion)");
            $query->bindValue(":user", $this->user());
            $query->bindValue(":table", $this->table);
            $query->bindValue(":id", (int) $id);
            $query->bindValue(":suggestion", mb_substr($suggestion, 0, 150));

            return $query->execute();
        }

        // ---------- Uso (estoque e O.S) ----------

        // Quantos registros usam o item: só os da loja ($user) ou de todas (null)
        public function usage($id, $user = null){
            $column = $this->col;
            $total = 0;

            $query = $this->connect->prepare("SELECT COUNT(*) FROM stock WHERE `".$column."` = :id".($user !== null ? " AND user_created = :user" : ""));
            $query->bindValue(":id", (int) $id);
            if($user !== null) $query->bindValue(":user", (int) $user);
            $query->execute();
            $total += (int) $query->fetchColumn();

            if($this->table == "products"){
                $query = $this->connect->prepare("SELECT COUNT(*) FROM orders WHERE product = :id".($user !== null ? " AND user_created = :user" : ""));
                $query->bindValue(":id", (int) $id);
                if($user !== null) $query->bindValue(":user", (int) $user);
                $query->execute();
                $total += (int) $query->fetchColumn();
            }

            return $total;
        }

        // Uso de todos os itens pela loja: [id => total]
        public function usageMap($user){
            $map = [];

            $query = $this->connect->prepare("SELECT `".$this->col."` AS id, COUNT(*) AS total FROM stock WHERE user_created = :user GROUP BY `".$this->col."`");
            $query->bindValue(":user", (int) $user);
            $query->execute();
            foreach($query->fetchAll() as $row){
                $map[$row['id']] = (int) $row['total'];
            }

            if($this->table == "products"){
                $query = $this->connect->prepare("SELECT product AS id, COUNT(*) AS total FROM orders WHERE user_created = :user GROUP BY product");
                $query->bindValue(":user", (int) $user);
                $query->execute();
                foreach($query->fetchAll() as $row){
                    $map[$row['id']] = (isset($map[$row['id']]) ? $map[$row['id']] : 0) + (int) $row['total'];
                }
            }

            return $map;
        }

        // ---------- Administração do catálogo (só o administrador do sistema) ----------

        // Itens do catálogo com quantas lojas usam e quantos registros
        public function adminGlobal(){
            $usage = "(SELECT COUNT(*) FROM stock s WHERE s.`".$this->col."` = t.id)";
            $stores = "(SELECT COUNT(DISTINCT s.user_created) FROM stock s WHERE s.`".$this->col."` = t.id)";

            if($this->table == "products"){
                $usage .= " + (SELECT COUNT(*) FROM orders o WHERE o.product = t.id)";
                $stores = "(SELECT COUNT(DISTINCT u) FROM (SELECT user_created AS u, product AS p FROM stock UNION SELECT user_created, product FROM orders) x WHERE x.p = t.id)";
            }

            return $this->connect->query("
                SELECT t.id, t.`".$this->col."` AS value, t.active, ".$usage." AS used, ".$stores." AS stores,
                       (SELECT COUNT(*) FROM catalog_hidden h WHERE h.table_name = '".$this->table."' AND h.item_id = t.id) AS hidden_by
                FROM `".$this->table."` t
                WHERE t.owner IS NULL
                ORDER BY t.active DESC, t.`".$this->col."`
            ")->fetchAll();
        }

        // Itens criados pelas lojas, agrupados pelo nome normalizado (candidatos a ir para o catálogo)
        public function adminStoreGroups(){
            $rows = $this->connect->query("
                SELECT t.id, t.`".$this->col."` AS value, t.owner, u.name AS store
                FROM `".$this->table."` t
                LEFT JOIN users u ON u.id = t.owner
                WHERE t.owner IS NOT NULL
                ORDER BY t.`".$this->col."`
            ")->fetchAll();

            $globals = [];
            foreach($this->connect->query("SELECT id, `".$this->col."` AS value FROM `".$this->table."` WHERE owner IS NULL")->fetchAll() as $row){
                $globals[self::normalize($row['value'])] = $row;
            }

            $groups = [];
            foreach($rows as $row){
                $key = self::normalize($row['value']);
                if(!isset($groups[$key])){
                    $groups[$key] = ["key" => $key, "names" => [], "ids" => [], "stores" => [], "global" => isset($globals[$key]) ? $globals[$key] : null];
                }
                $groups[$key]['names'][] = $row['value'];
                $groups[$key]['ids'][] = (int) $row['id'];
                $groups[$key]['stores'][$row['owner']] = $row['store'] ?: "Loja ".$row['owner'];
            }

            foreach($groups as &$group){
                // Grafia mais usada vira o nome do catálogo (empate: a com acento/maiúscula)
                $counts = array_count_values($group['names']);
                $names = array_keys($counts);
                usort($names, function($a, $b) use ($counts){
                    return $counts[$b] - $counts[$a] ?: (strlen($b) - strlen($a)) ?: strcmp($a, $b);
                });
                $group['name'] = $names[0];
                $group['used'] = array_sum(array_map(function($id){ return $this->usage($id); }, $group['ids']));
            }

            usort($groups, function($a, $b){ return count($b['stores']) - count($a['stores']) ?: strcmp($a['name'], $b['name']); });

            return $groups;
        }

        // Leva itens das lojas para o catálogo: cria (ou usa) o item global e troca as referências
        public function promote($ids, $name){
            if(!self::isAdmin() || empty($ids)){
                return false;
            }

            $ids = array_map("intval", $ids);
            $target = $this->findGlobalByName($name);

            $this->connect->beginTransaction();

            try{
                if(!$target){
                    $query = $this->connect->prepare("INSERT INTO `".$this->table."` (`".$this->col."`, owner) VALUES (:value, NULL)");
                    $query->bindValue(":value", $name);
                    $query->execute();
                    $targetId = (int) $this->connect->lastInsertId();
                }else{
                    $targetId = (int) $target['id'];
                }

                $this->remap($ids, $targetId);

                $in = implode(",", array_filter($ids, function($id) use ($targetId){ return $id !== $targetId; }));
                if($in !== ""){
                    $this->connect->exec("DELETE FROM `".$this->table."` WHERE owner IS NOT NULL AND id IN (".$in.")");
                    $this->connect->exec("DELETE FROM catalog_hidden WHERE table_name = '".$this->table."' AND item_id IN (".$in.")");
                }

                $this->connect->commit();
                return $targetId;
            }catch(Exception $error){
                $this->connect->rollBack();
                return false;
            }
        }

        // Junta itens do catálogo duplicados num só
        public function merge($fromId, $intoId){
            if(!self::isAdmin() || (int) $fromId === (int) $intoId){
                return false;
            }

            $this->connect->beginTransaction();
            try{
                $this->remap([(int) $fromId], (int) $intoId);
                $this->connect->exec("DELETE FROM `".$this->table."` WHERE id = ".(int) $fromId);
                $this->connect->exec("DELETE FROM catalog_hidden WHERE table_name = '".$this->table."' AND item_id = ".(int) $fromId);
                $this->connect->commit();
                return true;
            }catch(Exception $error){
                $this->connect->rollBack();
                return false;
            }
        }

        private function remap($ids, $targetId){
            $in = implode(",", array_map("intval", $ids));

            $this->connect->exec("UPDATE stock SET `".$this->col."` = ".(int) $targetId." WHERE `".$this->col."` IN (".$in.")");

            if($this->table == "products"){
                $this->connect->exec("UPDATE orders SET product = ".(int) $targetId." WHERE product IN (".$in.")");
            }
        }

        private function findGlobalByName($name){
            $target = self::normalize($name);
            foreach($this->connect->query("SELECT id, `".$this->col."` AS value FROM `".$this->table."` WHERE owner IS NULL")->fetchAll() as $row){
                if(self::normalize($row['value']) === $target){
                    return $row;
                }
            }
            return false;
        }

        // Desativar não apaga: O.S e estoque antigos continuam mostrando o nome
        public function setActive($id, $active){
            if(!self::isAdmin()){
                return false;
            }

            $query = $this->connect->prepare("UPDATE `".$this->table."` SET active = :active WHERE id = :id AND owner IS NULL");
            $query->bindValue(":active", $active ? 1 : 0);
            $query->bindValue(":id", (int) $id);

            return $query->execute();
        }

        // ---------- Sugestões (estático: valem para todas as tabelas) ----------

        public static function pendingSuggestions($connect){
            $rows = $connect->query("
                SELECT s.*, u.name AS store FROM catalog_suggestions s LEFT JOIN users u ON u.id = s.user_id
                WHERE s.status = 'pendente' ORDER BY s.id
            ")->fetchAll();

            foreach($rows as &$row){
                $column = self::TABLES[$row['table_name']];
                $item = $connect->query("SELECT `".$column."` FROM `".$row['table_name']."` WHERE id = ".(int) $row['item_id'])->fetchColumn();
                $row['current'] = $item === false ? "(apagado)" : $item;
            }

            return $rows;
        }

        public function connection(){
            return $this->connect;
        }
    }
?>
