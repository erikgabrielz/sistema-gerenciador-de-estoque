<?php

    // Caixa do dia: abertura (troco na gaveta), sangria/suprimento e fechamento com conferência
    class CashSession extends Model{

        private static $installed = false;
        private static $currentCache = [];

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                new CashFlow(0); // garante a tabela cash_entries
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `cash_sessions` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `store_id` int(11) NOT NULL,
                      `opened_by` int(11) NOT NULL,
                      `opened_at` datetime NOT NULL,
                      `opening_cash` decimal(12,2) NOT NULL DEFAULT 0,
                      `closed_by` int(11) NULL DEFAULT NULL,
                      `closed_at` datetime NULL DEFAULT NULL,
                      `expected` text NULL,
                      `counted` text NULL,
                      `difference` decimal(12,2) NULL DEFAULT NULL,
                      `notes` varchar(500) NOT NULL DEFAULT '',
                      PRIMARY KEY (`id`),
                      KEY `idx_session_store` (`store_id`, `closed_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `cash_moves` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `session_id` int(11) NOT NULL,
                      `store_id` int(11) NOT NULL,
                      `type` varchar(12) NOT NULL,
                      `amount` decimal(12,2) NOT NULL,
                      `reason` varchar(200) NOT NULL DEFAULT '',
                      `user_id` int(11) NOT NULL,
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      PRIMARY KEY (`id`),
                      KEY `idx_moves_session` (`session_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                // Lançamentos manuais pagos em dinheiro com o caixa aberto entram na conferência
                $columns = array_column($this->connect->query("SHOW COLUMNS FROM cash_entries")->fetchAll(), "Field");
                if(!in_array("session_id", $columns)){
                    $this->connect->exec("ALTER TABLE cash_entries ADD `session_id` int(11) NULL DEFAULT NULL");
                }
                self::$installed = true;
            }
        }

        // Caixa aberto da filial (cada filial tem o seu)
        public function current($store = null, $branch = null){
            $store = (int) ($store ?: $_SESSION['id']);
            $branch = (int) ($branch ?: Branch::current());
            $key = $store."-".$branch;
            if(array_key_exists($key, self::$currentCache)){
                return self::$currentCache[$key];
            }
            $sql = $this->connect->prepare("
                SELECT s.*, u.name AS opened_by_name FROM cash_sessions s LEFT JOIN users u ON u.id = s.opened_by
                WHERE s.store_id = :store AND s.closed_at IS NULL AND (s.branch_id = :branch OR s.branch_id IS NULL) ORDER BY s.id DESC LIMIT 1
            ");
            $sql->execute([":store" => $store, ":branch" => $branch]);
            return self::$currentCache[$key] = $sql->fetch() ?: null;
        }

        public function get($id){
            $sql = $this->connect->prepare("
                SELECT s.*, uo.name AS opened_by_name, uc.name AS closed_by_name
                FROM cash_sessions s LEFT JOIN users uo ON uo.id = s.opened_by LEFT JOIN users uc ON uc.id = s.closed_by
                WHERE s.id = :id AND s.store_id = :store AND ".Branch::sqlIn("s.branch_id")."
            ");
            $sql->execute([":id" => (int) $id, ":store" => (int) $_SESSION['id']]);
            return $sql->fetch();
        }

        public function open($openingCash){
            if($this->current()){
                return false;
            }
            $sql = $this->connect->prepare("INSERT INTO cash_sessions (store_id, opened_by, opened_at, opening_cash, branch_id) VALUES (:store, :user, NOW(), :cash, ".(int) Branch::current().")");
            $sql->execute([":store" => (int) $_SESSION['id'], ":user" => Access::userId(), ":cash" => $openingCash]);
            self::$currentCache = [];
            return (int) $this->connect->lastInsertId();
        }

        public function addMove($sessionId, $type, $amount, $reason){
            $sql = $this->connect->prepare("INSERT INTO cash_moves (session_id, store_id, type, amount, reason, user_id) VALUES (:session, :store, :type, :amount, :reason, :user)");
            $sql->execute([":session" => (int) $sessionId, ":store" => (int) $_SESSION['id'], ":type" => $type, ":amount" => $amount, ":reason" => mb_substr($reason, 0, 200), ":user" => Access::userId()]);
            return (int) $this->connect->lastInsertId();
        }

        public function moves($sessionId){
            $sql = $this->connect->prepare("SELECT m.*, u.name AS user_name FROM cash_moves m LEFT JOIN users u ON u.id = m.user_id WHERE m.session_id = :s AND m.store_id = :store ORDER BY m.id");
            $sql->execute([":s" => (int) $sessionId, ":store" => (int) $_SESSION['id']]);
            return $sql->fetchAll();
        }

        // Tudo que passou pelo caixa nesta sessão, por forma de pagamento
        public function summary($session){
            $id = (int) $session['id'];
            $store = (int) $_SESSION['id'];

            $byMethod = [];
            foreach(Payment::METHODS as $key => $label){
                $byMethod[$key] = ["label" => $label, "in" => 0.0, "out" => 0.0, "count" => 0];
            }

            $payments = $this->connect->prepare("
                SELECT p.*, u.name AS user_name FROM payments p LEFT JOIN users u ON u.id = p.user_id
                WHERE p.session_id = :s AND p.store_id = :store AND p.canceled_at IS NULL ORDER BY p.paid_at
            ");
            $payments->execute([":s" => $id, ":store" => $store]);
            $payments = $payments->fetchAll();
            foreach($payments as $p){
                $byMethod[$p['method']]['in'] += (float) $p['amount'];
                $byMethod[$p['method']]['count']++;
            }

            $entries = $this->connect->prepare("SELECT * FROM cash_entries WHERE session_id = :s AND store_id = :store AND paid_at IS NOT NULL ORDER BY id");
            $entries->execute([":s" => $id, ":store" => $store]);
            $entries = $entries->fetchAll();
            foreach($entries as $e){
                $method = isset($byMethod[$e['method']]) ? $e['method'] : "outro";
                $byMethod[$method][$e['kind'] == "entrada" ? "in" : "out"] += (float) $e['amount'];
                $byMethod[$method]['count']++;
            }

            $moves = $this->moves($id);
            $supply = 0; $withdraw = 0;
            foreach($moves as $m){
                $m['type'] == "suprimento" ? $supply += (float) $m['amount'] : $withdraw += (float) $m['amount'];
            }

            $cash = $byMethod['dinheiro'];
            $expectedCash = (float) $session['opening_cash'] + $cash['in'] - $cash['out'] + $supply - $withdraw;

            return [
                "methods" => $byMethod,
                "payments" => $payments,
                "entries" => $entries,
                "moves" => $moves,
                "supply" => $supply,
                "withdraw" => $withdraw,
                "expected_cash" => round($expectedCash, 2),
                "total_in" => array_sum(array_column($byMethod, "in")),
                "total_out" => array_sum(array_column($byMethod, "out"))
            ];
        }

        public function close($session, $counted, $notes){
            $summary = $this->summary($session);
            $expected = ["dinheiro" => $summary['expected_cash']];
            foreach($summary['methods'] as $key => $row){
                if($key !== "dinheiro") $expected[$key] = round($row['in'] - $row['out'], 2);
            }

            $difference = round((float) $counted['dinheiro'] - $summary['expected_cash'], 2);

            $sql = $this->connect->prepare("
                UPDATE cash_sessions SET closed_by = :user, closed_at = NOW(), expected = :expected, counted = :counted, difference = :diff, notes = :notes
                WHERE id = :id AND store_id = :store AND closed_at IS NULL
            ");
            $sql->execute([":user" => Access::userId(), ":expected" => json_encode($expected), ":counted" => json_encode($counted), ":diff" => $difference,
                ":notes" => mb_substr($notes, 0, 500), ":id" => (int) $session['id'], ":store" => (int) $_SESSION['id']]);
            self::$currentCache = [];
            return $sql->rowCount() > 0 ? $difference : null;
        }

        public function history($limit = 60, $currentOnly = false){
            $sql = $this->connect->prepare("
                SELECT s.*, uo.name AS opened_by_name, uc.name AS closed_by_name, b.name AS branch_name
                FROM cash_sessions s LEFT JOIN users uo ON uo.id = s.opened_by LEFT JOIN users uc ON uc.id = s.closed_by
                LEFT JOIN branches b ON b.id = s.branch_id
                WHERE s.store_id = :store AND ".($currentOnly ? Branch::sqlCurrent("s.branch_id") : Branch::sqlIn("s.branch_id"))." ORDER BY s.id DESC LIMIT ".(int) $limit
            );
            $sql->execute([":store" => (int) $_SESSION['id']]);
            return $sql->fetchAll();
        }
    }
?>
