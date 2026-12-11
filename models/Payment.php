<?php

    // Pagamentos recebidos: O.S (sinal / entrega / depois) e vendas do PDV.
    // Cada linha é uma forma de pagamento; uma venda pode ter várias (parte Pix, parte cartão).
    class Payment extends Model{

        private static $installed = false;

        const METHODS = [
            "dinheiro" => "Dinheiro",
            "pix" => "Pix",
            "debito" => "Cartão de débito",
            "credito" => "Cartão de crédito",
            "transferencia" => "Transferência",
            "boleto" => "Boleto",
            "outro" => "Outro"
        ];

        const STAGES = ["sinal" => "Sinal", "entrega" => "Na entrega", "posterior" => "Recebido depois", "venda" => "Venda"];

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `payments` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `store_id` int(11) NOT NULL,
                      `source` varchar(10) NOT NULL,
                      `source_id` int(11) NOT NULL,
                      `stage` varchar(10) NOT NULL DEFAULT '',
                      `method` varchar(20) NOT NULL,
                      `amount` decimal(12,2) NOT NULL,
                      `installments` tinyint(4) NOT NULL DEFAULT 1,
                      `fee` decimal(12,2) NOT NULL DEFAULT 0,
                      `paid_at` datetime NOT NULL,
                      `session_id` int(11) NULL DEFAULT NULL,
                      `user_id` int(11) NOT NULL DEFAULT 0,
                      `canceled_at` datetime NULL DEFAULT NULL,
                      `canceled_by` int(11) NULL DEFAULT NULL,
                      `cancel_reason` varchar(200) NOT NULL DEFAULT '',
                      PRIMARY KEY (`id`),
                      KEY `idx_pay_source` (`source`, `source_id`),
                      KEY `idx_pay_store_date` (`store_id`, `paid_at`),
                      KEY `idx_pay_session` (`session_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // Taxa da maquininha em % (Configurações > Pagamentos)
        public static function feeRate($method, $installments = 1){
            $key = null;
            if($method == "debito") $key = "fee_debito";
            if($method == "credito") $key = $installments > 1 ? "fee_credito_parcelado" : "fee_credito";
            if($method == "pix") $key = "fee_pix";

            if($key === null){
                return 0.0;
            }

            return max(0, (float) str_replace(",", ".", Setting::get($key)));
        }

        // Linhas do formulário: [[method, amount, installments], ...] => linhas válidas (centavos já convertidos)
        public static function parseLines($methods, $amounts, $installments = []){
            $lines = [];
            foreach((array) $methods as $i => $method){
                if(!isset(self::METHODS[$method])) continue;
                $raw = isset($amounts[$i]) ? preg_replace("/\D/", "", (string) $amounts[$i]) : "";
                $amount = $raw === "" ? 0 : ((int) $raw) / 100;
                if($amount <= 0) continue;
                $parcels = $method == "credito" ? max(1, min(18, (int) ($installments[$i] ?? 1))) : 1;
                $lines[] = ["method" => $method, "amount" => round($amount, 2), "installments" => $parcels];
            }
            return $lines;
        }

        // Configuração "só receber com o caixa aberto"
        public static function blockedByClosedCash($branch = null){
            return Setting::get("require_cash_open") === "1" && !(new CashSession())->current(null, $branch);
        }

        public static function total($lines){
            return round(array_sum(array_column($lines, "amount")), 2);
        }

        public function add($source, $sourceId, $stage, $lines, $paidAt = null){
            // O dinheiro entra na filial da O.S / da venda, no caixa aberto dessa filial
            $branch = $this->connect->prepare($source == "os" ? "SELECT branch_id FROM orders WHERE id = :id" : "SELECT branch_id FROM pos_sales WHERE id = :id");
            $branch->execute([":id" => (int) $sourceId]);
            $branch = (int) $branch->fetchColumn() ?: Branch::current();
            $session = (new CashSession())->current(null, $branch);
            $sql = $this->connect->prepare("
                INSERT INTO payments (store_id, source, source_id, stage, method, amount, installments, fee, paid_at, session_id, user_id, branch_id)
                VALUES (:store, :source, :source_id, :stage, :method, :amount, :installments, :fee, :paid_at, :session, :user, ".(int) $branch.")
            ");

            $ids = [];
            foreach($lines as $line){
                $fee = round($line['amount'] * self::feeRate($line['method'], $line['installments']) / 100, 2);
                $sql->bindValue(":store", (int) $_SESSION['id']);
                $sql->bindValue(":source", $source);
                $sql->bindValue(":source_id", (int) $sourceId);
                $sql->bindValue(":stage", $stage);
                $sql->bindValue(":method", $line['method']);
                $sql->bindValue(":amount", $line['amount']);
                $sql->bindValue(":installments", (int) $line['installments']);
                $sql->bindValue(":fee", $fee);
                $sql->bindValue(":paid_at", $paidAt ?: date("Y-m-d H:i:s"));
                $sql->bindValue(":session", $session ? (int) $session['id'] : null, $session ? PDO::PARAM_INT : PDO::PARAM_NULL);
                $sql->bindValue(":user", Access::userId());
                $sql->execute();
                $ids[] = (int) $this->connect->lastInsertId();
            }
            return $ids;
        }

        public function bySource($source, $sourceId, $withCanceled = true){
            $sql = $this->connect->prepare("
                SELECT p.*, u.name AS user_name
                FROM payments p LEFT JOIN users u ON u.id = p.user_id
                WHERE p.store_id = :store AND p.source = :source AND p.source_id = :id".($withCanceled ? "" : " AND p.canceled_at IS NULL")."
                ORDER BY p.paid_at, p.id
            ");
            $sql->execute([":store" => (int) $_SESSION['id'], ":source" => $source, ":id" => (int) $sourceId]);
            return $sql->fetchAll();
        }

        public function paid($source, $sourceId){
            $sql = $this->connect->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE store_id = :store AND source = :source AND source_id = :id AND canceled_at IS NULL");
            $sql->execute([":store" => (int) $_SESSION['id'], ":source" => $source, ":id" => (int) $sourceId]);
            return (float) $sql->fetchColumn();
        }

        public function get($id){
            $sql = $this->connect->prepare("SELECT * FROM payments WHERE id = :id AND store_id = :store");
            $sql->execute([":id" => (int) $id, ":store" => (int) $_SESSION['id']]);
            return $sql->fetch();
        }

        // Estorno: o pagamento continua no histórico, mas deixa de contar
        public function cancel($id, $reason){
            $sql = $this->connect->prepare("UPDATE payments SET canceled_at = NOW(), canceled_by = :by, cancel_reason = :reason WHERE id = :id AND store_id = :store AND canceled_at IS NULL");
            $sql->execute([":by" => Access::userId(), ":reason" => mb_substr($reason, 0, 200), ":id" => (int) $id, ":store" => (int) $_SESSION['id']]);
            return $sql->rowCount() > 0;
        }

        public function cancelSource($source, $sourceId, $reason){
            $sql = $this->connect->prepare("UPDATE payments SET canceled_at = NOW(), canceled_by = :by, cancel_reason = :reason WHERE store_id = :store AND source = :source AND source_id = :id AND canceled_at IS NULL");
            $sql->execute([":by" => Access::userId(), ":reason" => mb_substr($reason, 0, 200), ":store" => (int) $_SESSION['id'], ":source" => $source, ":id" => (int) $sourceId]);
            return $sql->rowCount();
        }

        public static function describe($lines){
            return implode(" + ", array_map(function($line){
                return (self::METHODS[$line['method']] ?? $line['method'])." R$ ".number_format($line['amount'], 2, ",", ".").((int) $line['installments'] > 1 ? " (".$line['installments']."x)" : "");
            }, $lines));
        }
    }
?>
