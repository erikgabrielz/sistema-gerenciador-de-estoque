<?php

    // Fluxo de caixa da loja.
    // Entradas automáticas: O.S entregues (valor cobrado, na data da entrega) e vendas de balcão do estoque.
    // Lançamentos manuais: despesas e outras entradas, pagos ou a pagar/receber (com vencimento).
    class CashFlow extends Model{

        private static $installed = false;
        private $store;

        // Filtro de filial: null = loja inteira (uso interno), "all" = filiais permitidas, número = uma filial
        public $branch = null;

        const CATEGORIES = [
            "entrada" => [
                "servico_avulso" => "Serviço avulso",
                "venda" => "Venda avulsa",
                "aporte" => "Aporte / dinheiro colocado",
                "emprestimo" => "Empréstimo recebido",
                "outros_entrada" => "Outras entradas"
            ],
            "saida" => [
                "pecas" => "Compra de peças / estoque",
                "aluguel" => "Aluguel",
                "contas" => "Energia, água e internet",
                "salarios" => "Salários e comissões",
                "prolabore" => "Retirada do dono (pró-labore)",
                "impostos" => "Impostos e taxas",
                "taxa_cartao" => "Taxa de cartão / maquininha",
                "ferramentas" => "Ferramentas e equipamentos",
                "marketing" => "Marketing e anúncios",
                "sistema" => "Sistemas e assinaturas",
                "transporte" => "Transporte / frete",
                "outros_saida" => "Outras despesas"
            ]
        ];

        const METHODS = [
            "dinheiro" => "Dinheiro",
            "pix" => "Pix",
            "debito" => "Cartão de débito",
            "credito" => "Cartão de crédito",
            "boleto" => "Boleto",
            "transferencia" => "Transferência",
            "outro" => "Outro"
        ];

        // Nomes das entradas automáticas
        const AUTO = ["os" => "Serviço (O.S)", "os_antiga" => "Serviço (O.S entregue)", "pdv" => "Venda (PDV)", "balcao" => "Venda do estoque (balcão)", "taxa" => "Taxa de cartão / maquininha"];

        public function __construct($store = null){
            parent::__construct();
            $this->store = (int) ($store !== null ? $store : ($_SESSION['id'] ?? 0));

            if(!self::$installed && !empty($this->connect)){
                self::$installed = true;
                new Order(); // colunas de pagamento da O.S usadas nas consultas do caixa
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `cash_entries` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `store_id` int(11) NOT NULL,
                      `kind` varchar(10) NOT NULL,
                      `category` varchar(30) NOT NULL,
                      `description` varchar(200) NOT NULL DEFAULT '',
                      `amount` decimal(12,2) NOT NULL,
                      `due_date` date NOT NULL,
                      `paid_at` date NULL DEFAULT NULL,
                      `method` varchar(20) NOT NULL DEFAULT '',
                      `series` varchar(20) NOT NULL DEFAULT '',
                      `created_by` int(11) NOT NULL DEFAULT 0,
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      PRIMARY KEY (`id`),
                      KEY `idx_cash_store_paid` (`store_id`, `paid_at`),
                      KEY `idx_cash_store_due` (`store_id`, `due_date`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // Condição SQL da filial para uma coluna; $manual = lançamentos manuais (vazio = geral da empresa)
        private function branchSql($column, $manual = false){
            if($this->branch === null) return "1 = 1";
            if(is_int($this->branch)) return $column." = ".$this->branch;
            return $manual ? "(".$column." IS NULL OR ".Branch::sqlIn($column).")" : Branch::sqlIn($column);
        }

        // O saldo inicial é da empresa: só vale quando o filtro cobre todas as filiais
        public function coversCompany(){
            if($this->branch === null) return true;
            $all = count((new Branch())->forStore($this->store, true));
            if(is_int($this->branch)) return $all <= 1;
            return count(Branch::accessibleIds()) >= $all;
        }

        // Pago hoje com o caixa aberto: entra na conferência do caixa do dia
        private function sessionFor($date, $branch = null){
            if($date !== date("Y-m-d")){
                return null;
            }
            $session = (new CashSession())->current($this->store, $branch ?: null);
            return $session ? (int) $session['id'] : null;
        }

        public static function categoryLabel($kind, $category){
            return isset(self::CATEGORIES[$kind][$category]) ? self::CATEGORIES[$kind][$category] : $category;
        }

        private function rows($sql, $params = []){
            $query = $this->connect->prepare($sql);
            $query->bindValue(":store", $this->store);
            foreach($params as $key => $value){
                $query->bindValue($key, $value);
            }
            $query->execute();
            return $query->fetchAll();
        }

        private function value($sql, $params = []){
            $rows = $this->rows($sql, $params);
            return empty($rows) ? 0 : (float) array_values($rows[0])[0];
        }

        // ---------- Lançamentos manuais ----------

        public function get($id){
            $rows = $this->rows("SELECT * FROM cash_entries WHERE id = :id AND store_id = :store", [":id" => (int) $id]);
            return $rows ? $rows[0] : false;
        }

        // $repeat > 1 cria parcelas/meses seguidos (ex.: aluguel). Só a primeira pode já estar paga.
        public function add($data, $repeat = 1){
            $repeat = max(1, min(36, (int) $repeat));
            $series = $repeat > 1 ? bin2hex(random_bytes(6)) : "";
            $ids = [];

            $sql = $this->connect->prepare("
                INSERT INTO cash_entries (store_id, kind, category, description, amount, due_date, paid_at, method, series, created_by, session_id, branch_id)
                VALUES (:store, :kind, :category, :description, :amount, :due, :paid, :method, :series, :by, :session, :branch)
            ");

            for($i = 0; $i < $repeat; $i++){
                // Mantém o dia do mês (31/01 + 1 mês = 28/02, e não 03/03)
                $first = new DateTime($data['due_date']);
                $target = (new DateTime($first->format("Y-m-01")))->modify("+".$i." month");
                $due = $target->format("Y-m-").str_pad(min((int) $first->format("d"), (int) $target->format("t")), 2, "0", STR_PAD_LEFT);

                $description = $data['description'].($repeat > 1 ? " (".($i + 1)."/".$repeat.")" : "");

                $sql->bindValue(":store", $this->store);
                $sql->bindValue(":kind", $data['kind']);
                $sql->bindValue(":category", $data['category']);
                $sql->bindValue(":description", mb_substr($description, 0, 200));
                $sql->bindValue(":amount", $data['amount']);
                $sql->bindValue(":due", $due);
                $sql->bindValue(":paid", $i === 0 ? $data['paid_at'] : null, $i === 0 && $data['paid_at'] ? PDO::PARAM_STR : PDO::PARAM_NULL);
                $sql->bindValue(":method", $i === 0 && $data['paid_at'] ? $data['method'] : "");
                $sql->bindValue(":series", $series);
                $sql->bindValue(":by", Access::userId());
                $sql->bindValue(":session", $i === 0 && $data['paid_at'] ? $this->sessionFor($data['paid_at'], $data['branch_id'] ?? null) : null);
                $sql->bindValue(":branch", !empty($data['branch_id']) ? (int) $data['branch_id'] : null, !empty($data['branch_id']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
                $sql->execute();
                $ids[] = (int) $this->connect->lastInsertId();
            }

            return $ids;
        }

        public function update($id, $data){
            $sql = $this->connect->prepare("
                UPDATE cash_entries SET kind = :kind, category = :category, description = :description, amount = :amount,
                       due_date = :due, paid_at = :paid, method = :method, branch_id = :branch
                WHERE id = :id AND store_id = :store
            ");
            $sql->bindValue(":kind", $data['kind']);
            $sql->bindValue(":category", $data['category']);
            $sql->bindValue(":description", mb_substr($data['description'], 0, 200));
            $sql->bindValue(":amount", $data['amount']);
            $sql->bindValue(":due", $data['due_date']);
            $sql->bindValue(":paid", $data['paid_at'] ?: null, $data['paid_at'] ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $sql->bindValue(":method", $data['method']);
            $sql->bindValue(":branch", !empty($data['branch_id']) ? (int) $data['branch_id'] : null, !empty($data['branch_id']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $sql->bindValue(":id", (int) $id);
            $sql->bindValue(":store", $this->store);
            return $sql->execute();
        }

        public function markPaid($id, $date, $method){
            $sql = $this->connect->prepare("UPDATE cash_entries SET paid_at = :paid, method = :method, session_id = :session WHERE id = :id AND store_id = :store AND paid_at IS NULL");
            $sql->bindValue(":paid", $date);
            $sql->bindValue(":method", $method);
            $entry = $this->get($id);
            $sql->bindValue(":session", $this->sessionFor($date, $entry ? $entry['branch_id'] : null));
            $sql->bindValue(":id", (int) $id);
            $sql->bindValue(":store", $this->store);
            $sql->execute();
            return $sql->rowCount() > 0;
        }

        // $future = true apaga também as próximas parcelas em aberto da mesma série
        public function delete($id, $future = false){
            $entry = $this->get($id);
            if(!$entry){
                return 0;
            }

            if($future && $entry['series'] !== ""){
                $sql = $this->connect->prepare("DELETE FROM cash_entries WHERE store_id = :store AND series = :series AND (id = :id OR (due_date >= :due AND paid_at IS NULL))");
                $sql->bindValue(":series", $entry['series']);
                $sql->bindValue(":due", $entry['due_date']);
            }else{
                $sql = $this->connect->prepare("DELETE FROM cash_entries WHERE store_id = :store AND id = :id");
            }
            $sql->bindValue(":id", (int) $id);
            $sql->bindValue(":store", $this->store);
            $sql->execute();
            return $sql->rowCount();
        }

        // ---------- Movimento (o que entrou e saiu de fato) ----------

        // Lista única: manuais pagos + O.S entregues + vendas de balcão, entre duas datas (Y-m-d)
        public function movements($start, $end){
            $range = [":start" => $start, ":end" => $end];
            $list = [];

            foreach($this->rows("
                SELECT id, kind, category, description, amount, paid_at AS day, method, series
                FROM cash_entries
                WHERE store_id = :store AND ".$this->branchSql("branch_id", true)." AND paid_at BETWEEN :start AND :end
            ", $range) as $row){
                $list[] = [
                    "source" => "manual", "id" => (int) $row['id'], "day" => $row['day'], "kind" => $row['kind'],
                    "category" => $row['category'], "label" => self::categoryLabel($row['kind'], $row['category']),
                    "description" => $row['description'], "method" => $row['method'], "amount" => (float) $row['amount']
                ];
            }

            // Pagamentos recebidos (O.S e PDV) e a taxa da maquininha de cada um
            new Payment();
            foreach($this->rows("
                SELECT p.id, p.source, p.source_id, DATE(p.paid_at) AS day, p.method, p.amount, p.installments, p.fee, p.stage, c.name
                FROM payments p
                LEFT JOIN orders o ON p.source = 'os' AND o.id = p.source_id
                LEFT JOIN clients c ON c.id = o.client
                WHERE p.store_id = :store AND ".$this->branchSql("p.branch_id")." AND p.canceled_at IS NULL AND DATE(p.paid_at) BETWEEN :start AND :end
            ", $range) as $row){
                $isOrder = $row['source'] == "os";
                $what = $isOrder ? "O.S #".$row['source_id'].($row['name'] ? " · ".$row['name'] : "") : "Venda #".$row['source_id'];
                $list[] = [
                    "source" => $isOrder ? "os" : "pdv", "id" => (int) $row['source_id'], "day" => $row['day'], "kind" => "entrada",
                    "category" => $isOrder ? "os" : "pdv", "label" => self::AUTO[$isOrder ? "os" : "pdv"],
                    "description" => $what.($isOrder && isset(Payment::STAGES[$row['stage']]) ? " · ".mb_strtolower(Payment::STAGES[$row['stage']]) : "").((int) $row['installments'] > 1 ? " · ".$row['installments']."x" : ""),
                    "method" => $row['method'], "amount" => (float) $row['amount']
                ];
                if((float) $row['fee'] > 0){
                    $list[] = [
                        "source" => "taxa", "id" => (int) $row['source_id'], "day" => $row['day'], "kind" => "saida",
                        "category" => "taxa", "label" => self::AUTO['taxa'],
                        "description" => $what." · ".(Payment::METHODS[$row['method']] ?? $row['method']), "method" => $row['method'], "amount" => (float) $row['fee']
                    ];
                }
            }

            // O.S entregues antes do controle de pagamentos: valor cheio na data da entrega
            foreach($this->rows("
                SELECT o.id, DATE(COALESCE(o.delivered_at, o.finished_at)) AS day, o.price, o.service, c.name
                FROM orders o
                INNER JOIN clients c ON c.id = o.client
                WHERE o.user_created = :store AND ".$this->branchSql("o.branch_id")." AND o.status = 'entregue' AND o.price > 0 AND o.payment_tracked = 0
                AND DATE(COALESCE(o.delivered_at, o.finished_at)) BETWEEN :start AND :end
            ", $range) as $row){
                $list[] = [
                    "source" => "os_antiga", "id" => (int) $row['id'], "day" => $row['day'], "kind" => "entrada",
                    "category" => "os", "label" => self::AUTO['os_antiga'],
                    "description" => "O.S #".$row['id']." · ".$row['name']." · ".mb_substr($row['service'], 0, 60), "method" => "", "amount" => (float) $row['price']
                ];
            }

            // Peças usadas em O.S também viram "venda" no estoque, mas o dinheiro já está no valor da O.S
            foreach($this->rows("
                SELECT s.id, DATE(s.sale_date) AS day, s.price, cat.category, p.product
                FROM sales s
                LEFT JOIN stock st ON st.id = s.stock_id
                LEFT JOIN categories cat ON cat.id = st.category
                LEFT JOIN products p ON p.id = st.product
                WHERE s.user_sale = :store AND ".$this->branchSql("st.branch_id")." AND s.order_id IS NULL AND s.pos_sale_id IS NULL AND DATE(s.sale_date) BETWEEN :start AND :end
            ", $range) as $row){
                $list[] = [
                    "source" => "balcao", "id" => (int) $row['id'], "day" => $row['day'], "kind" => "entrada",
                    "category" => "balcao", "label" => self::AUTO['balcao'],
                    "description" => trim(($row['category'] ?? "")." ".($row['product'] ?? "")) ?: "Venda do estoque", "method" => "", "amount" => (float) $row['price']
                ];
            }

            usort($list, function($a, $b){
                return strcmp($b['day'], $a['day']) ?: ($a['kind'] === $b['kind'] ? $b['amount'] <=> $a['amount'] : strcmp($a['kind'], $b['kind']));
            });

            return $list;
        }

        // Saldo no começo do dia $date: saldo inicial informado + tudo que entrou/saiu desde a data dele
        public function balanceBefore($date){
            $opening = $this->coversCompany() ? (float) str_replace(",", ".", Setting::get("cash_opening", $this->store)) : 0.0;
            $from = Setting::get("cash_opening_date", $this->store) ?: "1970-01-01";

            if($from === "1970-01-01" && $date <= $from){
                return 0;
            }

            // Antes da data do saldo inicial: volta desfazendo o que entrou e saiu até lá
            if($date <= $from){
                $total = 0;
                if($date < $from){
                    foreach($this->movements($date, date("Y-m-d", strtotime($from." -1 day"))) as $row){
                        $total += $row['kind'] === "entrada" ? $row['amount'] : -$row['amount'];
                    }
                }
                return $opening - $total;
            }

            $last = date("Y-m-d", strtotime($date." -1 day"));
            $total = 0;
            foreach($this->movements($from, $last) as $row){
                $total += $row['kind'] === "entrada" ? $row['amount'] : -$row['amount'];
            }

            return $opening + $total;
        }

        // ---------- A pagar / a receber ----------

        public function pending($until = null){
            $until = $until ?: date("Y-m-d", strtotime("+60 days"));

            $manual = $this->rows("
                SELECT * FROM cash_entries
                WHERE store_id = :store AND ".$this->branchSql("branch_id", true)." AND paid_at IS NULL AND due_date <= :until
                ORDER BY due_date, id
            ", [":until" => $until]);

            // O.S prontas esperando retirada e entregues com valor em aberto: dinheiro a receber
            $ready = $this->rows("
                SELECT * FROM (
                    SELECT o.id, o.status, o.finished_at, c.name, o.service,
                           o.price - (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.source = 'os' AND p.source_id = o.id AND p.canceled_at IS NULL) AS price
                    FROM orders o INNER JOIN clients c ON c.id = o.client
                    WHERE o.user_created = :store AND ".$this->branchSql("o.branch_id")." AND (o.status = 'concluida' OR (o.status = 'entregue' AND o.payment_tracked = 1))
                ) x WHERE price > 0.004
                ORDER BY status = 'concluida', finished_at
            ");

            return ["manual" => $manual, "ready" => $ready];
        }

        public function pendingTotals(){
            $rows = $this->rows("
                SELECT kind, COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount,
                       SUM(due_date < CURDATE()) AS late, COALESCE(SUM(CASE WHEN due_date < CURDATE() THEN amount ELSE 0 END), 0) AS late_amount
                FROM cash_entries WHERE store_id = :store AND ".$this->branchSql("branch_id", true)." AND paid_at IS NULL
                GROUP BY kind
            ");

            $totals = ["entrada" => ["total" => 0, "amount" => 0, "late" => 0, "late_amount" => 0], "saida" => ["total" => 0, "amount" => 0, "late" => 0, "late_amount" => 0]];
            foreach($rows as $row){
                $totals[$row['kind']] = ["total" => (int) $row['total'], "amount" => (float) $row['amount'], "late" => (int) $row['late'], "late_amount" => (float) $row['late_amount']];
            }

            $totals['ready_amount'] = $this->receivableOrders();
            return $totals;
        }

        // Projeção: saldo de hoje + o que vence nos próximos $days dias (manuais em aberto)
        public function projection($days = 30){
            $today = date("Y-m-d");
            $balance = $this->balanceBefore(date("Y-m-d", strtotime("+1 day")));

            $in = $this->value("SELECT COALESCE(SUM(amount), 0) FROM cash_entries WHERE store_id = :store AND ".$this->branchSql("branch_id", true)." AND paid_at IS NULL AND kind = 'entrada' AND due_date <= :until", [":until" => date("Y-m-d", strtotime("+".$days." days"))]);
            $out = $this->value("SELECT COALESCE(SUM(amount), 0) FROM cash_entries WHERE store_id = :store AND ".$this->branchSql("branch_id", true)." AND paid_at IS NULL AND kind = 'saida' AND due_date <= :until", [":until" => date("Y-m-d", strtotime("+".$days." days"))]);

            return ["today" => $balance, "in" => $in, "out" => $out, "ready" => $this->receivableOrders(), "end" => $balance + $in - $out];
        }

        // Total a receber das O.S (prontas + entregues com saldo)
        public function receivableOrders(){
            return $this->value("
                SELECT COALESCE(SUM(GREATEST(o.price - (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.source = 'os' AND p.source_id = o.id AND p.canceled_at IS NULL), 0)), 0)
                FROM orders o
                WHERE o.user_created = :store AND ".$this->branchSql("o.branch_id")." AND (o.status = 'concluida' OR (o.status = 'entregue' AND o.payment_tracked = 1))
            ");
        }
    }
?>
