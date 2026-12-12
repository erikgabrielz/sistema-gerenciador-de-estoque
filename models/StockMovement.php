<?php

    // Histórico de cada item do estoque: compras, vendas, uso em O.S e ajustes
    class StockMovement extends Model{

        private static $installed = false;

        const TYPES = [
            "cadastro" => "Cadastro inicial",
            "compra" => "Compra",
            "venda" => "Venda",
            "venda_cancelada" => "Venda cancelada (volta)",
            "uso_os" => "Usado em O.S",
            "uso_parceiro" => "Usado por parceiro em O.S",
            "ajuste" => "Ajuste manual",
            "transferencia_saida" => "Transferido para outra filial",
            "transferencia_entrada" => "Recebido de outra filial"
        ];

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `stock_movements` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `store_id` int(11) NOT NULL,
                      `stock_id` int(11) NOT NULL,
                      `type` varchar(20) NOT NULL,
                      `quantity` int(11) NOT NULL,
                      `balance` int(11) NULL DEFAULT NULL,
                      `unit_cost` double NULL DEFAULT NULL,
                      `ref` varchar(40) NOT NULL DEFAULT '',
                      `note` varchar(200) NOT NULL DEFAULT '',
                      `user_id` int(11) NOT NULL DEFAULT 0,
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      PRIMARY KEY (`id`),
                      KEY `idx_mov_item` (`stock_id`, `id`),
                      KEY `idx_mov_store` (`store_id`, `created`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // $quantity: positivo entra, negativo sai. O saldo é lido do estoque depois da mudança.
        public static function log($stockId, $type, $quantity, $ref = "", $note = "", $unitCost = null, $store = null){
            try{
                $model = new StockMovement();
                $row = $model->connect->prepare("SELECT quantity, branch_id FROM stock WHERE id = :id");
                $row->execute([":id" => (int) $stockId]);
                $row = $row->fetch();
                $balance = $row ? $row['quantity'] : false;

                $sql = $model->connect->prepare("
                    INSERT INTO stock_movements (store_id, stock_id, type, quantity, balance, unit_cost, ref, note, user_id, branch_id)
                    VALUES (:store, :stock, :type, :qty, :balance, :cost, :ref, :note, :user, :branch)
                ");
                $sql->execute([
                    ":store" => (int) ($store ?: ($_SESSION['id'] ?? 0)), ":stock" => (int) $stockId, ":type" => $type, ":qty" => (int) $quantity,
                    ":balance" => $balance === false ? null : (int) $balance, ":cost" => $unitCost, ":ref" => mb_substr($ref, 0, 40),
                    ":note" => mb_substr($note, 0, 200), ":user" => Access::userId(), ":branch" => $row ? $row['branch_id'] : null
                ]);
            }catch(Exception $error){
                error_log("StockMovement: ".$error->getMessage());
            }
        }

        public function byItem($stockId, $limit = 100){
            $sql = $this->connect->prepare("
                SELECT m.*, u.name AS user_name FROM stock_movements m LEFT JOIN users u ON u.id = m.user_id
                WHERE m.stock_id = :id AND m.store_id = :store ORDER BY m.id DESC LIMIT ".(int) $limit
            );
            $sql->execute([":id" => (int) $stockId, ":store" => (int) $_SESSION['id']]);
            return $sql->fetchAll();
        }
    }
?>
