<?php

    // Consultas dos relatórios do financeiro (sempre da loja logada e de um período)
    class Report extends Model{

        private $user;
        private $branchSql = null; // função coluna => condição da filial

        public function __construct($user_id){
            parent::__construct();
            $this->user = (int) $user_id;
            // Filiais: relatório da filial escolhida ou de todas as permitidas
            if(!empty($_SESSION['user-logged']) && (int) ($_SESSION['id'] ?? 0) === (int) $user_id){
                $this->branchSql = function($column){ return Branch::reportSql($column); };
            }
        }

        // Acrescenta a filial nas consultas de O.S, estoque e vendas (clientes são da empresa toda)
        private function scope($sql){
            if(!$this->branchSql) return $sql;
            $f = $this->branchSql;
            $sql = preg_replace_callback("/\b(o|r|prev|st)\.user_created = (:user\d*)/", function($m) use ($f){
                return $m[1].".user_created = ".$m[2]." AND ".$f($m[1].".branch_id");
            }, $sql);
            $sql = preg_replace_callback("/FROM stock WHERE user_created = :user/", function($m) use ($f){
                return "FROM stock WHERE user_created = :user AND ".$f("branch_id");
            }, $sql);
            $sql = preg_replace_callback("/\b(s\.)?user_sale = :user\b/", function($m) use ($f){
                $alias = $m[1] ?? "";
                return $m[0]." AND ".$alias."stock_id IN (SELECT id FROM stock WHERE ".$f("branch_id").")";
            }, $sql);
            return $sql;
        }

        private function rows($sql, $params = []){
            $query = $this->connect->prepare($this->scope($sql));
            $query->bindValue(":user", $this->user);

            foreach($params as $key => $value){
                $query->bindValue($key, $value);
            }

            $query->execute();
            return $query->fetchAll();
        }

        private function row($sql, $params = []){
            $rows = $this->rows($sql, $params);
            return isset($rows[0]) ? $rows[0] : [];
        }

        // Custo das peças de cada O.S
        const PARTS_COST = "(SELECT COALESCE(SUM(cost * quantity), 0) FROM order_parts WHERE order_parts.order_id = o.id)";
        const FINISHED = "o.status IN ('concluida', 'entregue')";

        // ---------- Faturamento e lucro ----------

        public function revenueTotals($start, $end){
            $services = $this->row("
                SELECT COUNT(*) AS orders, COALESCE(SUM(o.price), 0) AS revenue, COALESCE(SUM(".self::PARTS_COST."), 0) AS cost
                FROM orders o
                WHERE o.user_created = :user AND ".self::FINISHED." AND o.finished_at BETWEEN :start AND :end
            ", [":start" => $start, ":end" => $end]);

            $sales = $this->row("
                SELECT COUNT(*) AS sales, COALESCE(SUM(price), 0) AS value
                FROM sales WHERE user_sale = :user AND sale_date BETWEEN :start AND :end
            ", [":start" => $start, ":end" => $end]);

            $services['profit'] = $services['revenue'] - $services['cost'];
            $services['ticket'] = $services['orders'] > 0 ? $services['revenue'] / $services['orders'] : 0;
            $services['margin'] = $services['revenue'] > 0 ? $services['profit'] / $services['revenue'] * 100 : 0;

            return ["services" => $services, "sales" => $sales];
        }

        // Valores por dia (períodos curtos) ou por mês: [chave => [revenue, cost, profit, orders, sales_value]]
        public function revenueSeries($start, $end, $byMonth){
            $format = $byMonth ? "%Y-%m" : "%Y-%m-%d";

            $series = [];
            $cursor = new DateTime(substr($start, 0, 10));
            $last = new DateTime(substr($end, 0, 10));

            while($cursor <= $last){
                $key = $cursor->format($byMonth ? "Y-m" : "Y-m-d");
                $series[$key] = ["revenue" => 0, "cost" => 0, "profit" => 0, "orders" => 0, "sales_value" => 0, "sales" => 0];
                $cursor->modify($byMonth ? "first day of next month" : "+1 day");
            }

            foreach($this->rows("
                SELECT DATE_FORMAT(o.finished_at, '".$format."') AS k, COUNT(*) AS orders, SUM(o.price) AS revenue, SUM(".self::PARTS_COST.") AS cost
                FROM orders o
                WHERE o.user_created = :user AND ".self::FINISHED." AND o.finished_at BETWEEN :start AND :end
                GROUP BY k
            ", [":start" => $start, ":end" => $end]) as $row){
                if(isset($series[$row['k']])){
                    $series[$row['k']]['orders'] = (int) $row['orders'];
                    $series[$row['k']]['revenue'] = (float) $row['revenue'];
                    $series[$row['k']]['cost'] = (float) $row['cost'];
                    $series[$row['k']]['profit'] = (float) $row['revenue'] - (float) $row['cost'];
                }
            }

            foreach($this->rows("
                SELECT DATE_FORMAT(sale_date, '".$format."') AS k, COUNT(*) AS sales, SUM(price) AS value
                FROM sales WHERE user_sale = :user AND sale_date BETWEEN :start AND :end
                GROUP BY k
            ", [":start" => $start, ":end" => $end]) as $row){
                if(isset($series[$row['k']])){
                    $series[$row['k']]['sales'] = (int) $row['sales'];
                    $series[$row['k']]['sales_value'] = (float) $row['value'];
                }
            }

            return $series;
        }

        // ---------- Serviços ----------

        // O.S abertas no período, por status atual
        public function ordersByStatus($start, $end){
            $result = array_fill_keys(array_keys(ORDER_STATUS), 0);

            foreach($this->rows("
                SELECT status, COUNT(*) AS total FROM orders o
                WHERE o.user_created = :user AND o.created_at BETWEEN :start AND :end
                GROUP BY status
            ", [":start" => $start, ":end" => $end]) as $row){
                $result[$row['status']] = (int) $row['total'];
            }

            return $result;
        }

        // Tempo de reparo, prazo e orçamentos das O.S finalizadas/abertas no período
        public function serviceIndicators($start, $end){
            $finished = $this->row("
                SELECT COUNT(*) AS total,
                       AVG(TIMESTAMPDIFF(MINUTE, o.created_at, o.finished_at)) AS avg_minutes,
                       SUM(o.deadline IS NOT NULL) AS with_deadline,
                       SUM(o.deadline IS NOT NULL AND DATE(o.finished_at) <= o.deadline) AS on_time
                FROM orders o
                WHERE o.user_created = :user AND ".self::FINISHED." AND o.finished_at BETWEEN :start AND :end
            ", [":start" => $start, ":end" => $end]);

            $budget = $this->row("
                SELECT SUM(o.approval = 'aprovado') AS approved, SUM(o.approval = 'recusado') AS refused
                FROM orders o
                WHERE o.user_created = :user AND o.approval_at BETWEEN :start AND :end
            ", [":start" => $start, ":end" => $end]);

            $late = $this->row("
                SELECT COUNT(*) AS total FROM orders o
                WHERE o.user_created = :user AND o.status IN ('aguardando_aprovacao', 'aberta', 'em_andamento')
                AND o.deadline IS NOT NULL AND o.deadline < CURDATE()
            ");

            return [
                "finished" => (int) $finished['total'],
                "avg_minutes" => (float) $finished['avg_minutes'],
                "with_deadline" => (int) $finished['with_deadline'],
                "on_time" => (int) $finished['on_time'],
                "approved" => (int) $budget['approved'],
                "refused" => (int) $budget['refused'],
                "late_now" => (int) $late['total']
            ];
        }

        // Aparelhos mais atendidos (O.S abertas no período)
        public function topModels($start, $end, $limit = 10){
            return $this->rows("
                SELECT p.product AS model, COUNT(*) AS total,
                       SUM(CASE WHEN ".self::FINISHED." THEN o.price ELSE 0 END) AS revenue
                FROM orders o
                LEFT JOIN products p ON p.id = o.product
                WHERE o.user_created = :user AND o.created_at BETWEEN :start AND :end
                GROUP BY p.id, p.product
                ORDER BY total DESC, revenue DESC
                LIMIT ".(int) $limit,
            [":start" => $start, ":end" => $end]);
        }

        // Serviços mais feitos (pelo texto do campo "serviço", das O.S finalizadas)
        public function topServices($start, $end, $limit = 10){
            return $this->rows("
                SELECT MIN(TRIM(o.service)) AS service, COUNT(*) AS total, SUM(o.price) AS revenue,
                       SUM(o.price - ".self::PARTS_COST.") AS profit
                FROM orders o
                WHERE o.user_created = :user AND ".self::FINISHED." AND o.finished_at BETWEEN :start AND :end
                AND TRIM(o.service) <> '' AND o.warranty_of IS NULL
                GROUP BY LOWER(TRIM(o.service))
                ORDER BY total DESC, revenue DESC
                LIMIT ".(int) $limit,
            [":start" => $start, ":end" => $end]);
        }

        // ---------- Equipe ----------

        // Produtividade por técnico responsável (O.S finalizadas no período + retornos e abertas agora)
        public function byTechnician($start, $end){
            $rows = $this->rows("
                SELECT u.id, u.name, IF(u.store_id IS NULL, 'dono', u.role) AS role, u.status,
                       (SELECT COUNT(*) FROM orders o WHERE o.user_created = :user AND o.technician = u.id AND ".self::FINISHED." AND o.finished_at BETWEEN :start AND :end) AS finished,
                       (SELECT COALESCE(SUM(o.price), 0) FROM orders o WHERE o.user_created = :user2 AND o.technician = u.id AND ".self::FINISHED." AND o.finished_at BETWEEN :start2 AND :end2) AS revenue,
                       (SELECT COALESCE(SUM(o.price - ".self::PARTS_COST."), 0) FROM orders o WHERE o.user_created = :user3 AND o.technician = u.id AND ".self::FINISHED." AND o.finished_at BETWEEN :start3 AND :end3) AS profit,
                       (SELECT AVG(TIMESTAMPDIFF(MINUTE, o.created_at, o.finished_at)) FROM orders o WHERE o.user_created = :user4 AND o.technician = u.id AND ".self::FINISHED." AND o.finished_at BETWEEN :start4 AND :end4) AS avg_minutes,
                       (SELECT SUM(o.deadline IS NOT NULL) FROM orders o WHERE o.user_created = :user5 AND o.technician = u.id AND ".self::FINISHED." AND o.finished_at BETWEEN :start5 AND :end5) AS with_deadline,
                       (SELECT SUM(o.deadline IS NOT NULL AND DATE(o.finished_at) <= o.deadline) FROM orders o WHERE o.user_created = :user6 AND o.technician = u.id AND ".self::FINISHED." AND o.finished_at BETWEEN :start6 AND :end6) AS on_time,
                       (SELECT COUNT(*) FROM orders r INNER JOIN orders o ON o.id = r.warranty_of WHERE r.user_created = :user7 AND o.technician = u.id AND r.created_at BETWEEN :start7 AND :end7) AS returns,
                       (SELECT COUNT(*) FROM orders o WHERE o.user_created = :user8 AND o.technician = u.id AND o.status IN ('aguardando_aprovacao', 'aberta', 'em_andamento')) AS open_now
                FROM users u
                WHERE u.id = :user9 OR u.store_id = :user10
            ", array_merge(
                [":user2" => $this->user, ":user3" => $this->user, ":user4" => $this->user, ":user5" => $this->user, ":user6" => $this->user, ":user7" => $this->user, ":user8" => $this->user, ":user9" => $this->user, ":user10" => $this->user],
                [":start" => $start, ":end" => $end, ":start2" => $start, ":end2" => $end, ":start3" => $start, ":end3" => $end, ":start4" => $start, ":end4" => $end, ":start5" => $start, ":end5" => $end, ":start6" => $start, ":end6" => $end, ":start7" => $start, ":end7" => $end]
            ));

            $unassigned = $this->row("
                SELECT COUNT(*) AS finished, COALESCE(SUM(o.price), 0) AS revenue
                FROM orders o
                WHERE o.user_created = :user AND o.technician IS NULL AND ".self::FINISHED." AND o.finished_at BETWEEN :start AND :end
            ", [":start" => $start, ":end" => $end]);

            // Some com quem está desativado e não fez nada no período
            $rows = array_values(array_filter($rows, function($row){
                return (int) $row['status'] === 1 || (int) $row['finished'] > 0 || (int) $row['open_now'] > 0;
            }));
            usort($rows, function($a, $b){ return $b['finished'] <=> $a['finished'] ?: strcmp($a['name'], $b['name']); });

            return ["rows" => $rows, "unassigned" => $unassigned];
        }

        // ---------- Garantia ----------

        // Retornos abertos no período: quantos, resultado, custo e quanto tempo depois da entrega voltaram
        public function warrantySummary($start, $end){
            $returns = $this->row("
                SELECT COUNT(*) AS total,
                       SUM(r.warranty_result = 'analise') AS analysis,
                       SUM(r.warranty_result = 'coberta') AS covered,
                       SUM(r.warranty_result = 'negada' AND r.warranty_note NOT LIKE '%vencida%') AS denied,
                       SUM(r.warranty_result = 'negada' AND r.warranty_note LIKE '%vencida%') AS expired,
                       AVG(DATEDIFF(r.created_at, o.delivered_at)) AS avg_days,
                       SUM(CASE WHEN r.warranty_result = 'coberta' THEN (SELECT COALESCE(SUM(cost * quantity), 0) FROM order_parts WHERE order_parts.order_id = r.id) ELSE 0 END) AS covered_cost
                FROM orders r
                LEFT JOIN orders o ON o.id = r.warranty_of
                WHERE r.user_created = :user AND r.warranty_of IS NOT NULL AND r.created_at BETWEEN :start AND :end
            ", [":start" => $start, ":end" => $end]);

            $delivered = $this->row("
                SELECT COUNT(*) AS total FROM orders o
                WHERE o.user_created = :user AND o.status = 'entregue' AND o.delivered_at BETWEEN :start AND :end
            ", [":start" => $start, ":end" => $end]);

            $active = $this->row("
                SELECT COUNT(*) AS total FROM orders o
                WHERE o.user_created = :user AND o.status = 'entregue' AND o.warranty_until >= CURDATE()
            ");

            return [
                "total" => (int) $returns['total'],
                "analysis" => (int) $returns['analysis'],
                "covered" => (int) $returns['covered'],
                "denied" => (int) $returns['denied'],
                "expired" => (int) $returns['expired'],
                "avg_days" => $returns['avg_days'] !== null ? (float) $returns['avg_days'] : null,
                "covered_cost" => (float) $returns['covered_cost'],
                "delivered" => (int) $delivered['total'],
                "active" => (int) $active['total']
            ];
        }

        // Serviços que mais voltaram (pelo texto do serviço original)
        public function warrantyByService($start, $end, $limit = 8){
            return $this->rows("
                SELECT MIN(TRIM(o.service)) AS service, COUNT(*) AS total, SUM(r.warranty_result = 'coberta') AS covered
                FROM orders r
                INNER JOIN orders o ON o.id = r.warranty_of
                WHERE r.user_created = :user AND r.created_at BETWEEN :start AND :end
                GROUP BY LOWER(TRIM(o.service))
                ORDER BY total DESC
                LIMIT ".(int) $limit,
            [":start" => $start, ":end" => $end]);
        }

        // Motivos de garantia negada
        public function warrantyDenyReasons($start, $end){
            return $this->rows("
                SELECT CASE WHEN r.warranty_note LIKE 'Garantia vencida%' THEN 'Garantia vencida' ELSE SUBSTRING_INDEX(r.warranty_note, ':', 1) END AS reason, COUNT(*) AS total
                FROM orders r
                WHERE r.user_created = :user AND r.warranty_of IS NOT NULL AND r.warranty_result = 'negada' AND r.created_at BETWEEN :start AND :end
                GROUP BY reason
                ORDER BY total DESC
            ", [":start" => $start, ":end" => $end]);
        }

        // ---------- Estoque e vendas ----------

        // Peças mais usadas nas O.S finalizadas
        public function topParts($start, $end, $limit = 10){
            return $this->rows("
                SELECT MIN(op.description) AS description, SUM(op.quantity) AS quantity, SUM(op.cost * op.quantity) AS cost,
                       MAX(op.stock_id > 0) AS from_stock
                FROM order_parts op
                INNER JOIN orders o ON o.id = op.order_id
                WHERE o.user_created = :user AND ".self::FINISHED." AND o.finished_at BETWEEN :start AND :end
                GROUP BY CASE WHEN op.stock_id > 0 THEN CONCAT('s', op.stock_id) ELSE LOWER(TRIM(op.description)) END
                ORDER BY quantity DESC, cost DESC
                LIMIT ".(int) $limit,
            [":start" => $start, ":end" => $end]);
        }

        // Itens vendidos pela tela do Estoque (vendas novas guardam o item)
        public function topSold($start, $end, $limit = 10){
            return $this->rows("
                SELECT CONCAT_WS(' ', c.category, p.product) AS item, COUNT(*) AS quantity, SUM(s.price) AS value
                FROM sales s
                INNER JOIN stock st ON st.id = s.stock_id
                LEFT JOIN categories c ON c.id = st.category
                LEFT JOIN products p ON p.id = st.product
                WHERE s.user_sale = :user AND s.order_id IS NULL AND s.sale_date BETWEEN :start AND :end
                GROUP BY s.stock_id, item
                ORDER BY quantity DESC
                LIMIT ".(int) $limit,
            [":start" => $start, ":end" => $end]);
        }

        public function stockSummary($lowLimit){
            return $this->row("
                SELECT COUNT(*) AS items, COALESCE(SUM(quantity), 0) AS units, COALESCE(SUM(quantity * price), 0) AS value,
                       SUM(quantity <= 0) AS out_of_stock, SUM(quantity > 0 AND quantity <= :low) AS low
                FROM stock WHERE user_created = :user
            ", [":low" => (int) $lowLimit]);
        }

        // Itens com quantidade baixa, com o quanto saíram no período (para decidir o que repor primeiro)
        public function restock($lowLimit, $start, $end){
            return $this->rows("
                SELECT st.id, CONCAT_WS(' ', c.category, p.product) AS item, b.brand, st.quantity, st.price,
                       (SELECT COALESCE(SUM(op.quantity), 0) FROM order_parts op INNER JOIN orders o ON o.id = op.order_id
                         WHERE op.stock_id = st.id AND ".self::FINISHED." AND o.finished_at BETWEEN :start AND :end)
                     + (SELECT COUNT(*) FROM sales s WHERE s.stock_id = st.id AND s.order_id IS NULL AND s.sale_date BETWEEN :start2 AND :end2) AS used
                FROM stock st
                LEFT JOIN categories c ON c.id = st.category
                LEFT JOIN products p ON p.id = st.product
                LEFT JOIN brands b ON b.id = st.brand
                WHERE st.user_created = :user AND st.quantity <= :low
                ORDER BY used DESC, st.quantity ASC
                LIMIT 30
            ", [":low" => (int) $lowLimit, ":start" => $start, ":end" => $end, ":start2" => $start, ":end2" => $end]);
        }

        // Itens com estoque que não saíram nos últimos X dias (dinheiro parado)
        public function idleStock($days = 90){
            $since = date("Y-m-d H:i:s", strtotime("-".(int) $days." days"));

            return $this->rows("
                SELECT st.id, CONCAT_WS(' ', c.category, p.product) AS item, b.brand, st.quantity, st.price, st.quantity * st.price AS value
                FROM stock st
                LEFT JOIN categories c ON c.id = st.category
                LEFT JOIN products p ON p.id = st.product
                LEFT JOIN brands b ON b.id = st.brand
                WHERE st.user_created = :user AND st.quantity > 0
                AND NOT EXISTS (SELECT 1 FROM order_parts op INNER JOIN orders o ON o.id = op.order_id WHERE op.stock_id = st.id AND o.created_at >= :since)
                AND NOT EXISTS (SELECT 1 FROM sales s WHERE s.stock_id = st.id AND s.sale_date >= :since2)
                ORDER BY value DESC
                LIMIT 30
            ", [":since" => $since, ":since2" => $since]);
        }

        // ---------- Clientes ----------

        public function clientSummary($start, $end){
            $new = $this->row("SELECT COUNT(*) AS total FROM clients WHERE user_created = :user AND created_at BETWEEN :start AND :end", [":start" => $start, ":end" => $end]);

            // Atendidos no período e quantos já tinham O.S antes (recorrentes)
            $served = $this->row("
                SELECT COUNT(DISTINCT o.client) AS served,
                       COUNT(DISTINCT CASE WHEN EXISTS (
                           SELECT 1 FROM orders prev WHERE prev.client = o.client AND prev.user_created = :user2 AND prev.created_at < :start2
                       ) THEN o.client END) AS returning_clients
                FROM orders o
                WHERE o.user_created = :user AND o.created_at BETWEEN :start AND :end
            ", [":start" => $start, ":end" => $end, ":user2" => $this->user, ":start2" => $start]);

            $total = $this->row("SELECT COUNT(*) AS total FROM clients WHERE user_created = :user");

            return [
                "new" => (int) $new['total'],
                "served" => (int) $served['served'],
                "returning" => (int) $served['returning_clients'],
                "total" => (int) $total['total']
            ];
        }

        // Clientes que mais gastaram no período
        public function topClients($start, $end, $limit = 10){
            return $this->rows("
                SELECT c.id, c.name, c.phone, COUNT(*) AS orders, SUM(o.price) AS revenue, MAX(o.finished_at) AS last_order
                FROM orders o
                INNER JOIN clients c ON c.id = o.client
                WHERE o.user_created = :user AND ".self::FINISHED." AND o.finished_at BETWEEN :start AND :end
                GROUP BY c.id, c.name, c.phone
                ORDER BY revenue DESC, orders DESC
                LIMIT ".(int) $limit,
            [":start" => $start, ":end" => $end]);
        }

        // Clientes que não voltam há mais de X dias (para chamar de novo)
        public function inactiveClients($days = 180, $limit = 15){
            $since = date("Y-m-d H:i:s", strtotime("-".(int) $days." days"));

            return $this->rows("
                SELECT c.id, c.name, c.phone, COUNT(o.id) AS orders, SUM(CASE WHEN ".self::FINISHED." THEN o.price ELSE 0 END) AS revenue, MAX(o.created_at) AS last_order
                FROM clients c
                INNER JOIN orders o ON o.client = c.id
                WHERE c.user_created = :user
                GROUP BY c.id, c.name, c.phone
                HAVING last_order < :since
                ORDER BY revenue DESC
                LIMIT ".(int) $limit,
            [":since" => $since]);
        }
    }
?>
