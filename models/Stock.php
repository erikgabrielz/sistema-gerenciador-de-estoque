<?php

    class Stock extends Model{

        private $table = "stock";
        private static $installed = false;

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                // price = custo; sale_price = preço de venda; min_quantity = mínimo para repor (vazio = alerta geral da loja)
                $columns = array_column($this->connect->query("SHOW COLUMNS FROM ".$this->table)->fetchAll(), "Field");
                if(!in_array("sale_price", $columns)){
                    $this->connect->exec("ALTER TABLE ".$this->table." ADD `sale_price` double NULL DEFAULT NULL, ADD `min_quantity` int(11) NULL DEFAULT NULL");
                }
                self::$installed = true;
                new StockMovement();
            }
        }

        public function getStock($id = "", $user_id = ""){

            $response = false;
            $sql = "
            SELECT ".$this->table.".id, COALESCE(brands.brand, '') AS brand, COALESCE(categories.category, '') AS category, COALESCE(products.product, '') AS product, COALESCE(types.type, '') AS type, COALESCE(extras.extra, '') AS extra, COALESCE(suppliers.supplier, '') AS supplier, price, quantity, sale_price, min_quantity,
                   ".$this->table.".brand AS brand_id, ".$this->table.".category AS category_id, ".$this->table.".product AS product_id, ".$this->table.".supplier AS supplier_id
            FROM ".$this->table."
            LEFT JOIN brands on stock.brand = brands.id
            LEFT JOIN categories on stock.category = categories.id
            LEFT JOIN products on stock.product = products.id
            LEFT JOIN types on stock.type = types.id
            LEFT JOIN extras on stock.extra = extras.id
            LEFT JOIN suppliers on stock.supplier = suppliers.id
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

            // Filiais: lista = estoque da filial atual; item pelo id = qualquer filial permitida
            if(isset($_SESSION['id']) && (int) $user_id === (int) $_SESSION['id'] && !empty($_SESSION['user-logged'])){
                $where[] = empty($id) ? Branch::sqlCurrent($this->table.".branch_id") : Branch::sqlIn($this->table.".branch_id");
            }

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

            $sql = $this->connect->prepare("SELECT SUM(quantity) as total_quantity, SUM(price * quantity) AS total_price  FROM ".$this->table." WHERE user_created = :user_created AND ".Branch::reportSql("branch_id"));
            $sql->bindValue(":user_created", $_SESSION["id"]);
            $sql->execute();
            
            if($sql->rowCount() > 0){
                $response = $sql->fetch();
            }

            return $response;
        }

        public function add($data){
            $response = false;

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." (brand, category, product, supplier, type, extra, price, quantity, user_created, branch_id) VALUES (:brand, :category, :product, :supplier, :type, :extra, :price, :quantity, :user_created, ".(int) Branch::current().")");

            foreach($data as $key => $value){
                $key = ":".strtolower($key);
                if($key == ":price"){
                    $value = ((int) preg_replace("/\D/", "", $value)) / 100;
                }

                $sql->bindValue($key, $value);
            }

            $sql->bindValue(":user_created", $_SESSION['id']);

            if($sql->execute()){
                $response = (int) $this->connect->lastInsertId() ?: true;
            }

            return $response;
        }

        public function save($data){
            $response = false;

            $id = $data['id'];
            array_shift($data);

            $sql = $this->connect->prepare("UPDATE ".$this->table." SET brand=:brand, category=:category, product=:product, supplier=:supplier, type=:type, extra=:extra, price=:price, quantity=:quantity WHERE id = :id AND user_created = ".(int) $_SESSION['id']." AND ".Branch::sqlIn("branch_id"));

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

            $sql = $this->connect->prepare("SELECT id FROM ".$this->table." WHERE id = :id AND user_created = ".(int) $_SESSION['id']." AND ".Branch::sqlIn("branch_id"));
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
            $sql = $this->connect->prepare("UPDATE ".$this->table." SET `quantity` = `quantity` - 1 WHERE `id` = :id AND `quantity` > 0 AND user_created = ".(int) $_SESSION['id']." AND ".Branch::sqlIn("branch_id"));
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

        // Preço de venda e estoque mínimo (fora do STOCK_COLUMNS do config.php)
        public function setExtra($id, $salePrice, $minQuantity){
            $sql = $this->connect->prepare("UPDATE ".$this->table." SET sale_price = :sale, min_quantity = :min WHERE id = :id AND user_created = :store");
            $sql->bindValue(":sale", $salePrice, $salePrice === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $sql->bindValue(":min", $minQuantity, $minQuantity === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $sql->bindValue(":id", (int) $id);
            $sql->bindValue(":store", (int) $_SESSION['id']);
            return $sql->execute();
        }

        public function quantityOf($id){
            $sql = $this->connect->prepare("SELECT quantity FROM ".$this->table." WHERE id = :id AND user_created = :store");
            $sql->execute([":id" => (int) $id, ":store" => (int) $_SESSION['id']]);
            $value = $sql->fetchColumn();
            return $value === false ? null : (int) $value;
        }

        // Itens abaixo do mínimo (do item ou o alerta geral)
        public function toRestock($defaultMin){
            $sql = $this->connect->prepare("
                SELECT s.id, s.quantity, s.price, s.sale_price, COALESCE(s.min_quantity, :def) AS minimum, s.supplier AS supplier_id,
                       TRIM(CONCAT_WS(' ', c.category, p.product, b.brand)) AS name, sp.supplier,
                       (SELECT COALESCE(SUM(-m.quantity), 0) FROM stock_movements m WHERE m.stock_id = s.id AND m.quantity < 0 AND m.type IN ('venda', 'uso_os') AND m.created >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS used_30d
                FROM stock s
                LEFT JOIN categories c ON c.id = s.category LEFT JOIN products p ON p.id = s.product LEFT JOIN brands b ON b.id = s.brand
                LEFT JOIN suppliers sp ON sp.id = s.supplier
                WHERE s.user_created = :store AND ".Branch::sqlCurrent("s.branch_id")." AND s.quantity <= COALESCE(s.min_quantity, :def2)
                ORDER BY s.quantity, name
            ");
            $sql->execute([":def" => (int) $defaultMin, ":def2" => (int) $defaultMin, ":store" => (int) $_SESSION['id']]);
            return $sql->fetchAll();
        }
    }
