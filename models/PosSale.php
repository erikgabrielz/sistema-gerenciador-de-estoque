<?php

    // PDV: venda de balcão com vários itens, desconto e pagamento em uma ou mais formas
    class PosSale extends Model{

        private static $installed = false;

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                new Sale();
                new Payment();
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `pos_sales` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `store_id` int(11) NOT NULL,
                      `client_id` int(11) NULL DEFAULT NULL,
                      `subtotal` decimal(12,2) NOT NULL,
                      `discount` decimal(12,2) NOT NULL DEFAULT 0,
                      `total` decimal(12,2) NOT NULL,
                      `notes` varchar(200) NOT NULL DEFAULT '',
                      `user_id` int(11) NOT NULL,
                      `session_id` int(11) NULL DEFAULT NULL,
                      `created` datetime NOT NULL,
                      `canceled_at` datetime NULL DEFAULT NULL,
                      `canceled_by` int(11) NULL DEFAULT NULL,
                      `cancel_reason` varchar(200) NOT NULL DEFAULT '',
                      PRIMARY KEY (`id`),
                      KEY `idx_pos_store` (`store_id`, `created`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `pos_sale_items` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `sale_id` int(11) NOT NULL,
                      `stock_id` int(11) NOT NULL,
                      `description` varchar(200) NOT NULL,
                      `quantity` int(11) NOT NULL,
                      `unit_price` decimal(12,2) NOT NULL,
                      `unit_cost` decimal(12,2) NOT NULL DEFAULT 0,
                      PRIMARY KEY (`id`),
                      KEY `idx_pos_item_sale` (`sale_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // $items: [[stock_id, quantity, unit_price]]. Retorna id da venda ou texto do erro.
        public function create($items, $discount, $clientId, $lines, $notes = ""){
            $store = (int) $_SESSION['id'];
            $session = (new CashSession())->current();

            try{
                $this->connect->beginTransaction();

                $take = $this->connect->prepare("UPDATE stock SET quantity = quantity - :qty WHERE id = :id AND user_created = :store AND quantity >= :min AND ".Branch::sqlCurrent("branch_id"));
                $info = $this->connect->prepare("
                    SELECT s.price, TRIM(CONCAT(c.category, ' ', p.product, ' ', b.brand)) AS description
                    FROM stock s INNER JOIN categories c ON c.id = s.category INNER JOIN products p ON p.id = s.product INNER JOIN brands b ON b.id = s.brand
                    WHERE s.id = :id
                ");

                $subtotal = 0; $rows = [];
                foreach($items as $item){
                    $take->execute([":qty" => $item['quantity'], ":id" => $item['stock_id'], ":store" => $store, ":min" => $item['quantity']]);
                    $info->execute([":id" => $item['stock_id']]);
                    $data = $info->fetch();
                    if($take->rowCount() == 0 || !$data){
                        $this->connect->rollBack();
                        return "Sem estoque suficiente de \"".($data ? $data['description'] : "item")."\".";
                    }
                    $subtotal += $item['quantity'] * $item['unit_price'];
                    $rows[] = $item + ["description" => $data['description'], "unit_cost" => (float) $data['price']];
                }

                $subtotal = round($subtotal, 2);
                $discount = round(min(max(0, $discount), $subtotal), 2);
                $total = round($subtotal - $discount, 2);

                if(abs(Payment::total($lines) - $total) > 0.009){
                    $this->connect->rollBack();
                    return "O pagamento (R$ ".number_format(Payment::total($lines), 2, ",", ".").") não bate com o total da venda (R$ ".number_format($total, 2, ",", ".").").";
                }

                $sql = $this->connect->prepare("
                    INSERT INTO pos_sales (store_id, client_id, subtotal, discount, total, notes, user_id, session_id, created, branch_id)
                    VALUES (:store, :client, :subtotal, :discount, :total, :notes, :user, :session, NOW(), ".(int) Branch::current().")
                ");
                $sql->execute([":store" => $store, ":client" => $clientId ?: null, ":subtotal" => $subtotal, ":discount" => $discount, ":total" => $total,
                    ":notes" => mb_substr($notes, 0, 200), ":user" => Access::userId(), ":session" => $session ? (int) $session['id'] : null]);
                $saleId = (int) $this->connect->lastInsertId();

                $insertItem = $this->connect->prepare("INSERT INTO pos_sale_items (sale_id, stock_id, description, quantity, unit_price, unit_cost) VALUES (:sale, :stock, :desc, :qty, :price, :cost)");
                $insertSale = $this->connect->prepare("INSERT INTO sales (price, user_sale, stock_id, pos_sale_id) VALUES (:price, :store, :stock, :sale)");
                foreach($rows as $row){
                    $insertItem->execute([":sale" => $saleId, ":stock" => $row['stock_id'], ":desc" => $row['description'], ":qty" => $row['quantity'], ":price" => $row['unit_price'], ":cost" => $row['unit_cost']]);
                    // Uma linha por unidade em "sales", igual às vendas antigas (relatórios de mais vendidos)
                    for($i = 0; $i < $row['quantity']; $i++){
                        $insertSale->execute([":price" => $row['unit_cost'], ":store" => $store, ":stock" => $row['stock_id'], ":sale" => $saleId]);
                    }
                }

                $this->connect->commit();
            }catch(Exception $error){
                if($this->connect->inTransaction()) $this->connect->rollBack();
                error_log("PosSale: ".$error->getMessage());
                return "Não foi possível registrar a venda. Tente novamente.";
            }

            if($total > 0){
                (new Payment())->add("pdv", $saleId, "venda", $lines);
            }
            foreach($rows as $row){
                StockMovement::log($row['stock_id'], "venda", -$row['quantity'], "PDV #".$saleId);
            }

            return $saleId;
        }

        public function get($id){
            $sql = $this->connect->prepare("
                SELECT v.*, c.name AS client_name, c.phone AS client_phone, c.cpf AS client_cpf, u.name AS user_name
                FROM pos_sales v LEFT JOIN clients c ON c.id = v.client_id LEFT JOIN users u ON u.id = v.user_id
                WHERE v.id = :id AND v.store_id = :store AND ".Branch::sqlIn("v.branch_id")."
            ");
            $sql->execute([":id" => (int) $id, ":store" => (int) $_SESSION['id']]);
            $sale = $sql->fetch();
            if(!$sale) return false;

            $items = $this->connect->prepare("SELECT * FROM pos_sale_items WHERE sale_id = :id ORDER BY id");
            $items->execute([":id" => (int) $id]);
            $sale['items'] = $items->fetchAll();
            $sale['payments'] = (new Payment())->bySource("pdv", $id);
            return $sale;
        }

        public function cancel($id, $reason){
            $sale = $this->get($id);
            if(!$sale || $sale['canceled_at']){
                return false;
            }

            $this->connect->beginTransaction();
            $back = $this->connect->prepare("UPDATE stock SET quantity = quantity + :qty WHERE id = :id AND user_created = :store");
            foreach($sale['items'] as $item){
                $back->execute([":qty" => (int) $item['quantity'], ":id" => (int) $item['stock_id'], ":store" => (int) $_SESSION['id']]);
            }
            $this->connect->prepare("DELETE FROM sales WHERE pos_sale_id = :id AND user_sale = :store")->execute([":id" => (int) $id, ":store" => (int) $_SESSION['id']]);
            $this->connect->prepare("UPDATE pos_sales SET canceled_at = NOW(), canceled_by = :by, cancel_reason = :reason WHERE id = :id AND store_id = :store")
                ->execute([":by" => Access::userId(), ":reason" => mb_substr($reason, 0, 200), ":id" => (int) $id, ":store" => (int) $_SESSION['id']]);
            $this->connect->commit();

            (new Payment())->cancelSource("pdv", $id, "Venda cancelada: ".$reason);
            foreach($sale['items'] as $item){
                StockMovement::log($item['stock_id'], "venda_cancelada", (int) $item['quantity'], "PDV #".$id, $reason);
            }
            return $sale;
        }

        public function recent($limit = 30){
            $sql = $this->connect->prepare("
                SELECT v.*, c.name AS client_name, u.name AS user_name,
                       (SELECT SUM(quantity) FROM pos_sale_items i WHERE i.sale_id = v.id) AS items
                FROM pos_sales v LEFT JOIN clients c ON c.id = v.client_id LEFT JOIN users u ON u.id = v.user_id
                WHERE v.store_id = :store AND ".Branch::sqlCurrent("v.branch_id")." ORDER BY v.id DESC LIMIT ".(int) $limit
            );
            $sql->execute([":store" => (int) $_SESSION['id']]);
            return $sql->fetchAll();
        }
    }
?>
