<?php

    // Assinatura por módulos: cada módulo tem ativação (uma vez) + mensalidade; a loja recebe uma fatura por mês.
    // Grátis sempre: O.S, clientes, equipe e cadastros.
    class Subscription extends Model{

        private static $installed = false;

        // Valores de sugestão (o administrador altera em /admin/modulos)
        const DEFAULT_MODULES = [
            "estoque" => ["Estoque e PDV", "Controle de peças, custo e venda, compras, reposição e venda de balcão com recibo.", 49.90, 29.90, 1],
            "financeiro" => ["Financeiro e caixa", "Caixa do dia, fluxo de caixa, contas a pagar e receber, relatórios e taxa da maquininha.", 49.90, 29.90, 2],
            "whatsapp" => ["WhatsApp automático", "Mensagens automáticas a cada mudança da O.S, orçamento e via do cliente pelo WhatsApp da loja.", 69.90, 39.90, 3],
            "acompanhamento" => ["Acompanhamento em tempo real", "Página para o cliente acompanhar a O.S, aprovar orçamento e assinar a via digital.", 29.90, 19.90, 4],
            "antivirus" => ["App de remoção de vírus", "Programa para Windows que limpa celulares Android conectados no computador da loja.", 99.90, 29.90, 5],
            "filiais" => ["Filiais", "Outras unidades da loja com estoque, caixa e O.S próprios, transferência de peças e financeiro por filial. Mensalidade por filial extra (a matriz já está incluída).", 49.90, 39.90, 6]
        ];

        // Módulos cobrados por quantidade (mensalidade × filiais extras)
        public static function quantity($store, $key){
            if($key !== "filiais") return 1;
            return max(1, (new Branch())->extraCount($store));
        }

        private static $cache = [];

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `saas_modules` (
                      `module_key` varchar(30) NOT NULL,
                      `name` varchar(80) NOT NULL,
                      `description` varchar(255) NOT NULL DEFAULT '',
                      `setup_fee` decimal(10,2) NOT NULL DEFAULT 0,
                      `monthly_fee` decimal(10,2) NOT NULL DEFAULT 0,
                      `active` tinyint(1) NOT NULL DEFAULT 1,
                      `sort` int(11) NOT NULL DEFAULT 0,
                      PRIMARY KEY (`module_key`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `store_modules` (
                      `store_id` int(11) NOT NULL,
                      `module_key` varchar(30) NOT NULL,
                      `status` varchar(10) NOT NULL DEFAULT 'trial',
                      `trial_until` date NULL DEFAULT NULL,
                      `activated_at` datetime NULL DEFAULT NULL,
                      `setup_charged` tinyint(1) NOT NULL DEFAULT 0,
                      `canceled_at` datetime NULL DEFAULT NULL,
                      PRIMARY KEY (`store_id`, `module_key`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `invoices` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `store_id` int(11) NOT NULL,
                      `reference` varchar(7) NOT NULL,
                      `due_date` date NOT NULL,
                      `total` decimal(10,2) NOT NULL DEFAULT 0,
                      `status` varchar(10) NOT NULL DEFAULT 'aberta',
                      `paid_at` datetime NULL DEFAULT NULL,
                      `paid_note` varchar(200) NOT NULL DEFAULT '',
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      PRIMARY KEY (`id`),
                      KEY `idx_invoice_store` (`store_id`, `status`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `invoice_items` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `invoice_id` int(11) NOT NULL,
                      `module_key` varchar(30) NOT NULL,
                      `kind` varchar(12) NOT NULL,
                      `description` varchar(150) NOT NULL,
                      `amount` decimal(10,2) NOT NULL,
                      PRIMARY KEY (`id`),
                      KEY `idx_item_invoice` (`invoice_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");

                $insert = $this->connect->prepare("INSERT IGNORE INTO saas_modules (module_key, name, description, setup_fee, monthly_fee, sort) VALUES (:k, :n, :d, :s, :m, :o)");
                foreach(self::DEFAULT_MODULES as $key => $m){
                    $insert->execute([":k" => $key, ":n" => $m[0], ":d" => $m[1], ":s" => $m[2], ":m" => $m[3], ":o" => $m[4]]);
                }

                // Pedido de módulo feito pela loja, aguardando aprovação do administrador
                $columns = array_column($this->connect->query("SHOW COLUMNS FROM `store_modules`")->fetchAll(), "Field");
                if(!in_array("requested_at", $columns)){
                    $this->connect->exec("ALTER TABLE `store_modules` ADD `requested_at` datetime NULL DEFAULT NULL");
                }

                self::$installed = true;
            }
        }

        public function modules($onlyActive = false){
            return $this->connect->query("SELECT * FROM saas_modules".($onlyActive ? " WHERE active = 1" : "")." ORDER BY sort, name")->fetchAll();
        }

        public function module($key){
            $sql = $this->connect->prepare("SELECT * FROM saas_modules WHERE module_key = :k");
            $sql->execute([":k" => $key]);
            return $sql->fetch();
        }

        public function updateModule($key, $values){
            $sql = $this->connect->prepare("UPDATE saas_modules SET name = :n, description = :d, setup_fee = :s, monthly_fee = :m, active = :a WHERE module_key = :k");
            return $sql->execute([":n" => $values['name'], ":d" => $values['description'], ":s" => $values['setup_fee'], ":m" => $values['monthly_fee'], ":a" => $values['active'], ":k" => $key]);
        }

        public static function isAdminStore($store){
            static $admins = null;
            if($admins === null){
                $model = new Subscription();
                $admins = array_map("intval", $model->connect->query("SELECT id FROM users WHERE level = 1 AND store_id IS NULL")->fetchAll(PDO::FETCH_COLUMN));
            }
            return in_array((int) $store, $admins);
        }

        // Loja nova (ou que existia antes da assinatura): todos os módulos em teste
        public function ensure($store){
            $sql = $this->connect->prepare("SELECT module_key, trial_until FROM store_modules WHERE store_id = :s");
            $sql->execute([":s" => (int) $store]);
            $rows = $sql->fetchAll();
            $until = date("Y-m-d", strtotime("+".max(0, (int) Setting::get("saas_trial_days", 0))." days"));

            // Loja antiga e módulo novo (ex.: Filiais): entra em teste até o fim do teste da loja (ou fica inativo)
            if(!empty($rows)){
                $have = array_column($rows, "module_key");
                $missing = array_diff(array_keys(self::DEFAULT_MODULES), $have);
                if(empty($missing)) return;
                $trials = array_filter(array_column($rows, "trial_until"));
                $until = empty($trials) ? date("Y-m-d", strtotime("-1 day")) : max($trials);
                $insert = $this->connect->prepare("INSERT IGNORE INTO store_modules (store_id, module_key, status, trial_until) VALUES (:s, :k, 'trial', :u)");
                foreach($missing as $key){
                    $insert->execute([":s" => (int) $store, ":k" => $key, ":u" => $until]);
                }
                return;
            }
            $insert = $this->connect->prepare("INSERT IGNORE INTO store_modules (store_id, module_key, status, trial_until) VALUES (:s, :k, 'trial', :u)");
            foreach(array_keys(self::DEFAULT_MODULES) as $key){
                $insert->execute([":s" => (int) $store, ":k" => $key, ":u" => $until]);
            }
        }

        // Situação de cada módulo da loja: [key => [status, trial_until, enabled, reason...]]
        public function storeModules($store){
            $this->ensure($store);
            $sql = $this->connect->prepare("
                SELECT m.*, sm.status, sm.trial_until, sm.activated_at, sm.setup_charged, sm.canceled_at, sm.requested_at
                FROM saas_modules m LEFT JOIN store_modules sm ON sm.module_key = m.module_key AND sm.store_id = :s
                ORDER BY m.sort, m.name
            ");
            $sql->execute([":s" => (int) $store]);
            $blocked = $this->overdue($store);
            $today = date("Y-m-d");

            $list = [];
            foreach($sql->fetchAll() as $row){
                $status = $row['status'] ?: "off";
                $trialOn = $status == "trial" && $row['trial_until'] && $row['trial_until'] >= $today;
                $row['state'] = $status == "free" ? "cortesia" : ($status == "active" ? ($blocked ? "bloqueado" : "ativo") : ($trialOn ? "teste" : ($status == "trial" ? "teste_acabou" : ($status == "canceled" ? "cancelado" : "inativo"))));
                $row['enabled'] = in_array($row['state'], ["ativo", "teste", "cortesia"]);
                $row['requested'] = !empty($row['requested_at']) && !in_array($status, ["active", "free"]);
                $row['trial_days_left'] = $trialOn ? (int) floor((strtotime($row['trial_until']) - strtotime($today)) / 86400) : 0;
                $list[$row['module_key']] = $row;
            }
            return $list;
        }

        public static function has($key, $store = null){
            $store = (int) ($store ?: ($_SESSION['id'] ?? 0));
            if($store <= 0){
                return false;
            }
            if(self::isAdminStore($store)){
                return true;
            }
            if(!isset(self::$cache[$store])){
                self::$cache[$store] = (new Subscription())->storeModules($store);
            }
            return isset(self::$cache[$store][$key]) && self::$cache[$store][$key]['enabled'];
        }

        public static function forget($store){
            unset(self::$cache[(int) $store]);
        }

        // Fatura em aberto vencida há mais dias que a tolerância
        public function overdue($store){
            $sql = $this->connect->prepare("SELECT id, due_date, total FROM invoices WHERE store_id = :s AND status = 'aberta' AND DATE_ADD(due_date, INTERVAL :g DAY) < CURDATE() ORDER BY due_date LIMIT 1");
            $sql->bindValue(":s", (int) $store, PDO::PARAM_INT);
            $sql->bindValue(":g", max(0, (int) Setting::get("saas_grace_days", 0)), PDO::PARAM_INT);
            $sql->execute();
            return $sql->fetch() ?: null;
        }

        public function setStatus($store, $key, $status, $trialUntil = null, $extra = ""){
            $this->ensure($store);
            $before = $this->storeModules($store)[$key] ?? null;
            $sql = $this->connect->prepare("
                UPDATE store_modules SET status = :st,
                       activated_at = IF(:st2 IN ('active', 'free') AND activated_at IS NULL, NOW(), activated_at),
                       canceled_at = IF(:st3 = 'canceled', NOW(), NULL),
                       trial_until = COALESCE(:tu, trial_until),
                       requested_at = IF(:st4 IN ('active', 'free'), NULL, requested_at)
                WHERE store_id = :s AND module_key = :k
            ");
            $sql->execute([":st" => $status, ":st2" => $status, ":st3" => $status, ":st4" => $status, ":tu" => $trialUntil, ":s" => (int) $store, ":k" => $key]);
            self::forget($store);
            $this->syncAntivirus($store);

            // Log e aviso ao administrador de toda ativação / desativação
            $name = $before ? $before['name'] : (Module::NAMES[$key] ?? $key);
            $texts = [
                "active" => "Módulo ".$name." ATIVADO",
                "free" => "Módulo ".$name." ATIVADO como cortesia (sem cobrança)",
                "trial" => "Módulo ".$name." em teste até ".($trialUntil ? date("d/m/Y", strtotime($trialUntil)) : "-"),
                "canceled" => "Módulo ".$name." DESATIVADO"
            ];
            if(!$before || $before['status'] !== $status || $status === "trial"){
                AdminNotice::send($store, $key, $status, ($texts[$status] ?? "Módulo ".$name.": ".$status).($extra !== "" ? " · ".$extra : ""));
            }
        }

        // Itens que a ativação vai cobrar: ativação (só na 1ª vez) + mensalidade do mês, se ainda não cobrada
        public function quote($store, $key){
            $module = $this->module($key);
            $modules = $this->storeModules($store);
            if(!$module || !isset($modules[$key])){
                return [];
            }

            $items = [];
            if(!(int) $modules[$key]['setup_charged'] && (float) $module['setup_fee'] > 0){
                $items[] = ["module_key" => $key, "kind" => "ativacao", "description" => "Ativação · ".$module['name'], "amount" => (float) $module['setup_fee']];
            }
            if((float) $module['monthly_fee'] > 0 && !$this->billed($store, $key, date("Y-m"))){
                $qty = self::quantity($store, $key);
                $items[] = ["module_key" => $key, "kind" => "mensalidade", "description" => "Mensalidade ".date("m/Y")." · ".$module['name'].($key == "filiais" ? " (".$qty." filial".($qty > 1 ? "is" : "")." extra)" : ""), "amount" => round((float) $module['monthly_fee'] * $qty, 2)];
            }
            return $items;
        }

        // Ativa o módulo e gera a fatura (feito pelo administrador)
        public function activate($store, $key){
            $module = $this->module($key);
            $modules = $this->storeModules($store);
            if(!$module || !(int) $module['active'] || !isset($modules[$key]) || in_array($modules[$key]['status'], ["active", "free"])){
                return false;
            }

            $items = $this->quote($store, $key);
            $total = array_sum(array_column($items, "amount"));
            $this->setStatus($store, $key, "active", null, $total > 0 ? "fatura de R$ ".number_format($total, 2, ",", ".") : "sem cobrança nesta fatura");
            $this->connect->prepare("UPDATE store_modules SET setup_charged = 1 WHERE store_id = :s AND module_key = :k")->execute([":s" => (int) $store, ":k" => $key]);

            $invoice = empty($items) ? null : $this->createInvoice($store, date("Y-m"), date("Y-m-d", strtotime("+".max(0, (int) Setting::get("saas_due_days", 0))." days")), $items);
            return ["invoice" => $invoice, "items" => $items];
        }

        // ---------- Pedido de módulo: a loja solicita, o administrador aprova depois do pagamento ----------

        public function request($store, $key){
            $module = $this->module($key);
            $modules = $this->storeModules($store);
            if(!$module || !(int) $module['active'] || !isset($modules[$key]) || in_array($modules[$key]['status'], ["active", "free"]) || $modules[$key]['requested']){
                return false;
            }

            $total = array_sum(array_column($this->quote($store, $key), "amount"));
            $this->connect->prepare("UPDATE store_modules SET requested_at = NOW() WHERE store_id = :s AND module_key = :k")->execute([":s" => (int) $store, ":k" => $key]);
            self::forget($store);
            AdminNotice::send($store, $key, "request", "Módulo ".$module['name']." SOLICITADO pela loja · R$ ".number_format($total, 2, ",", ".")." · aguardando pagamento e aprovação");
            return ["total" => $total];
        }

        public function cancelRequest($store, $key, $byAdmin = false){
            $modules = $this->storeModules($store);
            if(!isset($modules[$key]) || !$modules[$key]['requested']){
                return false;
            }
            $this->connect->prepare("UPDATE store_modules SET requested_at = NULL WHERE store_id = :s AND module_key = :k")->execute([":s" => (int) $store, ":k" => $key]);
            self::forget($store);
            AdminNotice::send($store, $key, "request", "Pedido do módulo ".$modules[$key]['name'].($byAdmin ? " RECUSADO pelo administrador" : " cancelado pela loja"));
            return true;
        }

        // Administrador aprova: ativa, gera a fatura e já marca como paga
        public function approve($store, $key){
            $result = $this->activate($store, $key);
            if($result && $result['invoice']){
                $this->setInvoiceStatus($result['invoice'], "paga", "Pago na solicitação do módulo");
            }
            return $result;
        }

        public function pendingRequests(){
            return $this->connect->query("
                SELECT sm.store_id, sm.module_key, sm.requested_at, m.name AS module_name, COALESCE(st.value, u.name) AS store_name
                FROM store_modules sm
                INNER JOIN saas_modules m ON m.module_key = sm.module_key
                INNER JOIN users u ON u.id = sm.store_id
                LEFT JOIN settings st ON st.user_id = sm.store_id AND st.name = 'store_name'
                WHERE sm.requested_at IS NOT NULL AND sm.status NOT IN ('active', 'free')
                ORDER BY sm.requested_at
            ")->fetchAll();
        }

        private function billed($store, $key, $reference){
            $sql = $this->connect->prepare("
                SELECT COUNT(*) FROM invoice_items i INNER JOIN invoices f ON f.id = i.invoice_id
                WHERE f.store_id = :s AND f.reference = :r AND f.status <> 'cancelada' AND i.module_key = :k AND i.kind = 'mensalidade'
            ");
            $sql->execute([":s" => (int) $store, ":r" => $reference, ":k" => $key]);
            return (int) $sql->fetchColumn() > 0;
        }

        public function createInvoice($store, $reference, $due, $items){
            $total = round(array_sum(array_column($items, "amount")), 2);
            $sql = $this->connect->prepare("INSERT INTO invoices (store_id, reference, due_date, total) VALUES (:s, :r, :d, :t)");
            $sql->execute([":s" => (int) $store, ":r" => $reference, ":d" => $due, ":t" => $total]);
            $id = (int) $this->connect->lastInsertId();
            $insert = $this->connect->prepare("INSERT INTO invoice_items (invoice_id, module_key, kind, description, amount) VALUES (:i, :k, :kind, :d, :a)");
            foreach($items as $item){
                $insert->execute([":i" => $id, ":k" => $item['module_key'], ":kind" => $item['kind'], ":d" => $item['description'], ":a" => $item['amount']]);
            }
            return $id;
        }

        // Fatura do mês: a partir do dia de cobrança, uma fatura por loja com as mensalidades dos módulos ativos.
        // Roda no painel do administrador e no script diário. Não duplica.
        public function generateMonthly(){
            $day = max(1, min(28, (int) Setting::get("saas_billing_day", 0)));
            if((int) date("j") < $day){
                return 0;
            }
            $reference = date("Y-m");
            $due = date("Y-m-").str_pad($day, 2, "0", STR_PAD_LEFT);
            $due = max($due, date("Y-m-d", strtotime("+".max(0, (int) Setting::get("saas_due_days", 0))." days")));
            $created = 0;

            $rows = $this->connect->query("
                SELECT sm.store_id, sm.module_key, m.name, m.monthly_fee
                FROM store_modules sm INNER JOIN saas_modules m ON m.module_key = sm.module_key
                INNER JOIN users u ON u.id = sm.store_id AND u.status = 1
                WHERE sm.status = 'active' AND m.monthly_fee > 0
                ORDER BY sm.store_id, m.sort
            ")->fetchAll();

            $byStore = [];
            foreach($rows as $row){
                if(self::isAdminStore($row['store_id']) || $this->billed($row['store_id'], $row['module_key'], $reference)) continue;
                $qty = self::quantity($row['store_id'], $row['module_key']);
                $byStore[$row['store_id']][] = ["module_key" => $row['module_key'], "kind" => "mensalidade", "description" => "Mensalidade ".date("m/Y")." · ".$row['name'].($row['module_key'] == "filiais" ? " (".$qty." filial".($qty > 1 ? "is" : "")." extra)" : ""), "amount" => round((float) $row['monthly_fee'] * $qty, 2)];
            }
            foreach($byStore as $store => $items){
                $this->createInvoice($store, $reference, $due, $items);
                $created++;
            }
            return $created;
        }

        public function invoices($store = null, $status = null, $limit = 200){
            $where = []; $params = [];
            if($store !== null){ $where[] = "f.store_id = :s"; $params[":s"] = (int) $store; }
            if($status !== null){ $where[] = "f.status = :st"; $params[":st"] = $status; }
            $sql = $this->connect->prepare("
                SELECT f.*, u.name AS owner_name, u.email AS owner_email,
                       (SELECT value FROM settings st WHERE st.user_id = f.store_id AND st.name = 'store_name') AS store_name
                FROM invoices f LEFT JOIN users u ON u.id = f.store_id
                ".($where ? "WHERE ".implode(" AND ", $where) : "")."
                ORDER BY f.status = 'aberta' DESC, f.due_date DESC, f.id DESC LIMIT ".(int) $limit
            );
            $sql->execute($params);
            return $sql->fetchAll();
        }

        public function invoice($id){
            $sql = $this->connect->prepare("SELECT * FROM invoices WHERE id = :id");
            $sql->execute([":id" => (int) $id]);
            $invoice = $sql->fetch();
            if($invoice){
                $items = $this->connect->prepare("SELECT * FROM invoice_items WHERE invoice_id = :id ORDER BY id");
                $items->execute([":id" => (int) $id]);
                $invoice['items'] = $items->fetchAll();
            }
            return $invoice;
        }

        public function setInvoiceStatus($id, $status, $note = ""){
            $sql = $this->connect->prepare("UPDATE invoices SET status = :st, paid_at = IF(:st2 = 'paga', NOW(), NULL), paid_note = :n WHERE id = :id");
            $sql->execute([":st" => $status, ":st2" => $status, ":n" => mb_substr($note, 0, 200), ":id" => (int) $id]);
            $invoice = $this->invoice($id);
            if($invoice){
                self::forget($invoice['store_id']);
                $this->syncAntivirus($invoice['store_id']);
                $labels = ["paga" => "paga: módulos liberados", "cancelada" => "cancelada", "aberta" => "reaberta"];
                AdminNotice::send($invoice['store_id'], "", "fatura", "Fatura #".(int) $id." (R$ ".number_format($invoice['total'], 2, ",", ".").") ".($labels[$status] ?? $status));
            }
            return $invoice;
        }

        // Lojas para o painel do administrador
        public function stores(){
            return $this->connect->query("
                SELECT u.id, u.name, u.email, u.user, u.status, u.level, u.created,
                       (SELECT value FROM settings st WHERE st.user_id = u.id AND st.name = 'store_name') AS store_name,
                       (SELECT value FROM settings st WHERE st.user_id = u.id AND st.name = 'store_phone') AS store_phone,
                       (SELECT COUNT(*) FROM users e WHERE e.store_id = u.id) AS team,
                       (SELECT MAX(s.created) FROM sessions s WHERE s.user_id = u.id OR s.user_id IN (SELECT e.id FROM users e WHERE e.store_id = u.id)) AS last_login,
                       (SELECT COUNT(*) FROM orders o WHERE o.user_created = u.id) AS orders,
                       (SELECT COALESCE(SUM(total), 0) FROM invoices f WHERE f.store_id = u.id AND f.status = 'aberta') AS open_amount,
                       (SELECT MIN(due_date) FROM invoices f WHERE f.store_id = u.id AND f.status = 'aberta') AS open_due
                FROM users u
                WHERE u.store_id IS NULL
                ORDER BY u.id DESC
            ")->fetchAll();
        }

        public function mrr(){
            $total = 0;
            foreach($this->connect->query("
                SELECT sm.store_id, sm.module_key, m.monthly_fee FROM store_modules sm INNER JOIN saas_modules m ON m.module_key = sm.module_key
                INNER JOIN users u ON u.id = sm.store_id AND u.status = 1 AND u.level <> 1
                WHERE sm.status = 'active'
            ")->fetchAll() as $row){
                $total += (float) $row['monthly_fee'] * self::quantity($row['store_id'], $row['module_key']);
            }
            return $total;
        }

        // Desativações automáticas do dia anterior (rodado pelo script diário): avisa o administrador
        public function dailyNotices(){
            $count = 0;
            foreach($this->connect->query("
                SELECT sm.store_id, sm.module_key, m.name FROM store_modules sm INNER JOIN saas_modules m ON m.module_key = sm.module_key
                WHERE sm.status = 'trial' AND sm.trial_until = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
            ")->fetchAll() as $row){
                AdminNotice::send($row['store_id'], $row['module_key'], "teste_fim", "Teste do módulo ".$row['name']." terminou: módulo DESATIVADO automaticamente");
                $this->syncAntivirus($row['store_id']);
                $count++;
            }
            $grace = max(0, (int) Setting::get("saas_grace_days", 0));
            $sql = $this->connect->prepare("SELECT id, store_id, total FROM invoices WHERE status = 'aberta' AND DATE_ADD(due_date, INTERVAL :g DAY) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)");
            $sql->bindValue(":g", $grace, PDO::PARAM_INT);
            $sql->execute();
            foreach($sql->fetchAll() as $row){
                AdminNotice::send($row['store_id'], "", "bloqueio", "Fatura #".$row['id']." (R$ ".number_format($row['total'], 2, ",", ".").") vencida: módulos pagos BLOQUEADOS automaticamente");
                $this->syncAntivirus($row['store_id']);
                $count++;
            }
            return $count;
        }

        // App de remoção de vírus: espelha o módulo da loja na liberação usada pelo programa (tabela module_access)
        public function syncAntivirus($store){
            try{
                if(!class_exists("ModuleAccess")) return;
                self::forget($store);
                $modules = $this->storeModules($store);
                if(!isset($modules['antivirus'])) return;
                $m = $modules['antivirus'];
                $enabled = self::isAdminStore($store) || $m['enabled'];
                $expires = $m['state'] == "teste" ? $m['trial_until']." 23:59:59" : null;
                (new ModuleAccess())->setAndroidAccess((int) $store, $enabled, $expires, (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0));
            }catch(Throwable $error){
                error_log("syncAntivirus: ".$error->getMessage());
            }
        }
    }
?>
