<?php

    // Compra de mercadoria: soma no estoque, recalcula o custo médio e lança a despesa no fluxo de caixa
    class StockPurchase extends Model{

        private static $installed = false;

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                new Stock();
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `stock_purchases` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `store_id` int(11) NOT NULL,
                      `supplier_id` int(11) NULL DEFAULT NULL,
                      `invoice` varchar(60) NOT NULL DEFAULT '',
                      `purchase_date` date NOT NULL,
                      `total` decimal(12,2) NOT NULL DEFAULT 0,
                      `cash_entry_id` int(11) NULL DEFAULT NULL,
                      `notes` varchar(200) NOT NULL DEFAULT '',
                      `user_id` int(11) NOT NULL,
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      PRIMARY KEY (`id`),
                      KEY `idx_purchase_store` (`store_id`, `purchase_date`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `stock_purchase_items` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `purchase_id` int(11) NOT NULL,
                      `stock_id` int(11) NOT NULL,
                      `description` varchar(200) NOT NULL,
                      `quantity` int(11) NOT NULL,
                      `unit_cost` decimal(12,2) NOT NULL,
                      `old_cost` decimal(12,2) NULL DEFAULT NULL,
                      `new_cost` decimal(12,2) NULL DEFAULT NULL,
                      PRIMARY KEY (`id`),
                      KEY `idx_purchase_items` (`purchase_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // $items: [[stock_id, quantity, unit_cost]]; $payment: [paid(bool), method, due_date]
        public function create($supplierId, $invoice, $date, $items, $payment, $notes = ""){
            $store = (int) $_SESSION['id'];
            $read = $this->connect->prepare("
                SELECT s.quantity, s.price, TRIM(CONCAT(c.category, ' ', p.product, ' ', b.brand)) AS description
                FROM stock s INNER JOIN categories c ON c.id = s.category INNER JOIN products p ON p.id = s.product INNER JOIN brands b ON b.id = s.brand
                WHERE s.id = :id AND s.user_created = :store AND ".Branch::sqlCurrent("s.branch_id")." FOR UPDATE
            ");
            $update = $this->connect->prepare("UPDATE stock SET quantity = quantity + :qty, price = :cost WHERE id = :id AND user_created = :store");

            try{
                $this->connect->beginTransaction();
                $rows = []; $total = 0;

                foreach($items as $item){
                    $read->execute([":id" => $item['stock_id'], ":store" => $store]);
                    $current = $read->fetch();
                    if(!$current){
                        $this->connect->rollBack();
                        return "Item do estoque inválido.";
                    }
                    $qty = max(0, (int) $current['quantity']);
                    $oldCost = (float) $current['price'];
                    // Custo médio ponderado: o que já tinha + o que chegou
                    $newCost = $qty > 0 ? round(($qty * $oldCost + $item['quantity'] * $item['unit_cost']) / ($qty + $item['quantity']), 2) : $item['unit_cost'];
                    $update->execute([":qty" => $item['quantity'], ":cost" => $newCost, ":id" => $item['stock_id'], ":store" => $store]);
                    $total += $item['quantity'] * $item['unit_cost'];
                    $rows[] = $item + ["description" => $current['description'], "old_cost" => $oldCost, "new_cost" => $newCost];
                }

                $total = round($total, 2);
                $sql = $this->connect->prepare("INSERT INTO stock_purchases (store_id, supplier_id, invoice, purchase_date, total, notes, user_id, branch_id) VALUES (:store, :supplier, :invoice, :date, :total, :notes, :user, ".(int) Branch::current().")");
                $sql->execute([":store" => $store, ":supplier" => $supplierId ?: null, ":invoice" => mb_substr($invoice, 0, 60), ":date" => $date, ":total" => $total, ":notes" => mb_substr($notes, 0, 200), ":user" => Access::userId()]);
                $id = (int) $this->connect->lastInsertId();

                $insert = $this->connect->prepare("INSERT INTO stock_purchase_items (purchase_id, stock_id, description, quantity, unit_cost, old_cost, new_cost) VALUES (:p, :s, :d, :q, :c, :o, :n)");
                foreach($rows as $row){
                    $insert->execute([":p" => $id, ":s" => $row['stock_id'], ":d" => $row['description'], ":q" => $row['quantity'], ":c" => $row['unit_cost'], ":o" => $row['old_cost'], ":n" => $row['new_cost']]);
                }
                $this->connect->commit();
            }catch(Exception $error){
                if($this->connect->inTransaction()) $this->connect->rollBack();
                error_log("StockPurchase: ".$error->getMessage());
                return "Não foi possível registrar a compra.";
            }

            foreach($rows as $row){
                StockMovement::log($row['stock_id'], "compra", $row['quantity'], "Compra #".$id, $invoice !== "" ? "NF ".$invoice : "", $row['unit_cost']);
            }

            // Despesa no fluxo de caixa (paga agora ou a pagar no vencimento)
            if($total > 0){
                $supplier = $supplierId ? (new Supplier())->find($supplierId) : null;
                $cash = new CashFlow();
                $entry = $cash->add([
                    "kind" => "saida", "category" => "pecas",
                    "description" => "Compra #".$id.($supplier ? " · ".$supplier['supplier'] : "").($invoice !== "" ? " · NF ".$invoice : ""),
                    "amount" => $total,
                    "due_date" => $payment['paid'] ? $date : $payment['due_date'],
                    "paid_at" => $payment['paid'] ? $date : null,
                    "method" => $payment['paid'] ? $payment['method'] : "",
                    "branch_id" => Branch::current()
                ], 1);
                $this->connect->prepare("UPDATE stock_purchases SET cash_entry_id = :e WHERE id = :id")->execute([":e" => $entry[0], ":id" => $id]);
            }

            return $id;
        }

        public function recent($limit = 30){
            $sql = $this->connect->prepare("
                SELECT pu.*, sp.supplier, u.name AS user_name, ce.paid_at AS cash_paid_at, ce.due_date AS cash_due,
                       (SELECT SUM(quantity) FROM stock_purchase_items i WHERE i.purchase_id = pu.id) AS units
                FROM stock_purchases pu
                LEFT JOIN suppliers sp ON sp.id = pu.supplier_id
                LEFT JOIN users u ON u.id = pu.user_id
                LEFT JOIN cash_entries ce ON ce.id = pu.cash_entry_id
                WHERE pu.store_id = :store AND ".Branch::sqlCurrent("pu.branch_id")." ORDER BY pu.id DESC LIMIT ".(int) $limit
            );
            $sql->execute([":store" => (int) $_SESSION['id']]);
            return $sql->fetchAll();
        }

        public function get($id){
            $sql = $this->connect->prepare("
                SELECT pu.*, sp.supplier, u.name AS user_name, ce.paid_at AS cash_paid_at, ce.due_date AS cash_due, ce.method AS cash_method
                FROM stock_purchases pu LEFT JOIN suppliers sp ON sp.id = pu.supplier_id LEFT JOIN users u ON u.id = pu.user_id
                LEFT JOIN cash_entries ce ON ce.id = pu.cash_entry_id
                WHERE pu.id = :id AND pu.store_id = :store AND ".Branch::sqlIn("pu.branch_id")."
            ");
            $sql->execute([":id" => (int) $id, ":store" => (int) $_SESSION['id']]);
            $purchase = $sql->fetch();
            if($purchase){
                $items = $this->connect->prepare("SELECT * FROM stock_purchase_items WHERE purchase_id = :id ORDER BY id");
                $items->execute([":id" => (int) $id]);
                $purchase['items'] = $items->fetchAll();
            }
            return $purchase;
        }
    }
?>
