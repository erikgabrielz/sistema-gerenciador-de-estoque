<?php
    class financeiroController extends Controller{

        const REPORTS = [
            "faturamento" => "Faturamento e lucro",
            "servicos" => "Serviços",
            "estoque" => "Estoque e vendas",
            "clientes" => "Clientes"
        ];

        public function index(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            Access::require("financeiro", "/painel");
            Module::require("financeiro");

            $data = $this->period("/financeiro");

            $startTime = $data['start']." 00:00:00";
            $endTime = $data['end']." 23:59:59";

            $stock = new Stock();
            $sale = new Sale();
            $order = new Order();

            $data['statistics']['stock'] = $stock->getStatistics();
            $data['statistics']['sales'] = $sale->getSale($startTime, $endTime);
            $data['statistics']['orders'] = $order->getProfit($startTime, $endTime);
            $data['finished'] = $order->getFinishedInPeriod($startTime, $endTime);
            $data['branches'] = Branch::accessible();
            $data['branchFilter'] = Branch::reportFilter();
            $data['title'] = "Financeiro - ".APP_NAME;

            $this->loadView("finance/finance", $data);
        }

        // Relatórios: /financeiro/relatorios/servicos?periodo=mes
        public function relatorios($type = "faturamento"){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("relatorios", "/painel");
            Module::require("financeiro");

            if(!isset(self::REPORTS[$type])){
                $type = "faturamento";
            }

            $data = $this->period("/financeiro/relatorios/".$type);

            $start = $data['start']." 00:00:00";
            $end = $data['end']." 23:59:59";
            $report = new Report($_SESSION['id']);

            switch($type){
                case "faturamento":
                    // Mesmo tamanho de período, logo antes, para comparar
                    $days = (int) ((strtotime($data['end']) - strtotime($data['start'])) / 86400) + 1;
                    $previousEnd = date("Y-m-d", strtotime($data['start']." -1 day"));
                    $previousStart = date("Y-m-d", strtotime($previousEnd." -".($days - 1)." days"));

                    $data['totals'] = $report->revenueTotals($start, $end);
                    $data['previous'] = $report->revenueTotals($previousStart." 00:00:00", $previousEnd." 23:59:59");
                    $data['previousLabel'] = date("d/m/Y", strtotime($previousStart))." a ".date("d/m/Y", strtotime($previousEnd));
                    $data['byMonth'] = $days > 62;
                    $data['series'] = $report->revenueSeries($start, $end, $data['byMonth']);
                    break;

                case "servicos":
                    $data['byStatus'] = $report->ordersByStatus($start, $end);
                    $data['indicators'] = $report->serviceIndicators($start, $end);
                    $data['topModels'] = $report->topModels($start, $end);
                    $data['topServices'] = $report->topServices($start, $end);
                    $data['warranty'] = $report->warrantySummary($start, $end);
                    $data['warrantyServices'] = $report->warrantyByService($start, $end);
                    $data['warrantyReasons'] = $report->warrantyDenyReasons($start, $end);
                    $data['technicians'] = $report->byTechnician($start, $end);
                    break;

                case "estoque":
                    $low = (int) Setting::get("low_stock_limit");
                    $data['lowLimit'] = $low;
                    $data['summary'] = $report->stockSummary($low);
                    $data['topParts'] = $report->topParts($start, $end);
                    $data['topSold'] = $report->topSold($start, $end);
                    $data['restock'] = $report->restock($low, $start, $end);
                    $data['idle'] = $report->idleStock(90);
                    break;

                case "clientes":
                    $data['summary'] = $report->clientSummary($start, $end);
                    $data['topClients'] = $report->topClients($start, $end);
                    $data['inactive'] = $report->inactiveClients(180);
                    break;
            }

            $data['type'] = $type;
            $data['reports'] = self::REPORTS;
            $data['branches'] = Branch::accessible();
            $data['branchFilter'] = Branch::reportFilter();
            $data['title'] = self::REPORTS[$type]." - Relatórios - ".APP_NAME;

            $this->loadView("finance/reports", $data);
        }

        // ---------- Fluxo de caixa ----------

        public function caixa(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("financeiro", "/painel");
            Module::require("financeiro");

            $data = $this->period("/financeiro/caixa");
            $cash = new CashFlow();
            $cash->branch = $this->branchFilter();

            $data['movements'] = $cash->movements($data['start'], $data['end']);
            $data['opening'] = $cash->balanceBefore($data['start']);
            $data['pending'] = $cash->pending();
            $data['pendingTotals'] = $cash->pendingTotals();
            $data['projection'] = $cash->projection(30);
            $data['openingSetting'] = ["value" => Setting::get("cash_opening"), "date" => Setting::get("cash_opening_date")];
            $data['coversCompany'] = $cash->coversCompany();
            $data['branches'] = Branch::accessible();
            $data['branchFilter'] = Branch::reportFilter();

            // Totais, por dia e por categoria
            $in = 0; $out = 0; $days = []; $categories = ["entrada" => [], "saida" => []];
            foreach($data['movements'] as $row){
                $row['kind'] === "entrada" ? $in += $row['amount'] : $out += $row['amount'];

                if(!isset($days[$row['day']])) $days[$row['day']] = ["in" => 0, "out" => 0];
                $days[$row['day']][$row['kind'] === "entrada" ? "in" : "out"] += $row['amount'];

                $key = $row['label'];
                $categories[$row['kind']][$key] = (isset($categories[$row['kind']][$key]) ? $categories[$row['kind']][$key] : 0) + $row['amount'];
            }
            arsort($categories['entrada']);
            arsort($categories['saida']);

            // Dia a dia com saldo acumulado (inclui dias sem movimento só no gráfico)
            $series = [];
            $balance = $data['opening'];
            $cursor = new DateTime($data['start']);
            $last = new DateTime($data['end']);
            while($cursor <= $last){
                $day = $cursor->format("Y-m-d");
                $dayIn = isset($days[$day]) ? $days[$day]['in'] : 0;
                $dayOut = isset($days[$day]) ? $days[$day]['out'] : 0;
                $balance += $dayIn - $dayOut;
                $series[$day] = ["in" => $dayIn, "out" => $dayOut, "balance" => $balance];
                $cursor->modify("+1 day");
            }

            $data['totals'] = ["in" => $in, "out" => $out, "result" => $in - $out, "closing" => $data['opening'] + $in - $out];
            $data['series'] = $series;
            $data['categories'] = $categories;
            $data['csrfToken'] = $this->cashToken();
            $data['title'] = "Fluxo de caixa - ".APP_NAME;

            $this->loadView("finance/cashflow", $data);
        }

        // Novo lançamento ou edição (id no POST)
        public function caixaSalvar(){
            $this->cashGuard();
            $back = $this->cashBack();

            $kind = isset($_POST['kind']) && in_array($_POST['kind'], ["entrada", "saida"]) ? $_POST['kind'] : "";
            $category = isset($_POST['category']) ? (string) $_POST['category'] : "";
            $description = trim(preg_replace("/\s+/", " ", isset($_POST['description']) ? $_POST['description'] : ""));
            $amount = isset($_POST['amount']) ? preg_replace("/\D/", "", $_POST['amount']) : "";
            $amount = $amount === "" ? 0 : ((int) $amount) / 100;
            $due = isset($_POST['due_date']) ? (string) $_POST['due_date'] : "";
            $paid = !empty($_POST['paid']);
            $paidAt = isset($_POST['paid_at']) && $_POST['paid_at'] !== "" ? (string) $_POST['paid_at'] : $due;
            // Já pago e sem vencimento: vence no dia do pagamento
            if($paid && $due === ""){
                $due = $paidAt;
            }
            $method = isset($_POST['method']) && isset(CashFlow::METHODS[$_POST['method']]) ? $_POST['method'] : "";
            $repeat = isset($_POST['repeat']) ? (int) $_POST['repeat'] : 1;

            if($kind === "" || !isset(CashFlow::CATEGORIES[$kind][$category])){
                $this->flash("Escolha se é entrada ou saída e a categoria.", $back);
            }
            if($amount <= 0 || $amount > 9999999){
                $this->flash("Informe o valor.", $back);
            }
            if(!$this->validDate($due) || ($paid && !$this->validDate($paidAt))){
                $this->flash("Informe uma data válida.", $back);
            }
            if($paid && $paidAt > date("Y-m-d")){
                $this->flash("A data do pagamento não pode ser no futuro. Para uma conta que ainda vai vencer, desmarque \"já foi pago\".", $back);
            }
            if($paid && $method === ""){
                $this->flash("Escolha a forma de pagamento.", $back);
            }

            // Filial do lançamento (vazio = despesa/receita da empresa toda)
            $branch = isset($_POST['branch_id']) && $_POST['branch_id'] !== "" ? (int) $_POST['branch_id'] : null;
            if($branch !== null && !Branch::canUse($branch)){
                $branch = Branch::current();
            }
            if($branch === null && !Branch::multiple()){
                $branch = Branch::current();
            }

            $entry = ["kind" => $kind, "category" => $category, "description" => mb_substr($description, 0, 150), "amount" => round($amount, 2), "due_date" => $due, "paid_at" => $paid ? $paidAt : null, "method" => $paid ? $method : "", "branch_id" => $branch];
            $cash = new CashFlow();
            $money = "R$ ".number_format($amount, 2, ",", ".");
            $label = CashFlow::categoryLabel($kind, $category).($description !== "" ? " · ".$description : "");

            $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
            if($id > 0){
                if(!$cash->get($id)){
                    $this->flash("Lançamento não encontrado.", $back);
                }
                $cash->update($id, $entry);
                Audit::log("caixa_editado", $id, ($kind == "entrada" ? "Entrada " : "Saída ").$money." · ".$label);
                $this->ok("Lançamento atualizado.", $back);
            }

            $repeat = max(1, min(36, $repeat));
            $ids = $cash->add($entry, $repeat);
            Audit::log("caixa_lancamento", $ids[0], ($kind == "entrada" ? "Entrada " : "Saída ").$money." · ".$label.($repeat > 1 ? " · ".$repeat." meses" : "").($paid ? "" : " · em aberto, vence ".date("d/m/Y", strtotime($due))));
            $this->ok(($kind == "entrada" ? "Entrada" : "Saída")." de ".$money." lançada".($repeat > 1 ? " para ".$repeat." meses" : "").".", $back);
        }

        public function caixaPagar($id = ""){
            $this->cashGuard();
            $back = $this->cashBack();

            $date = isset($_POST['paid_at']) && $this->validDate($_POST['paid_at']) ? $_POST['paid_at'] : date("Y-m-d");
            $method = isset($_POST['method']) && isset(CashFlow::METHODS[$_POST['method']]) ? $_POST['method'] : "";
            if($method === ""){
                $this->flash("Escolha a forma de pagamento.", $back);
            }
            if($date > date("Y-m-d")){
                $this->flash("A data do pagamento não pode ser no futuro.", $back);
            }

            $cash = new CashFlow();
            $entry = $cash->get((int) $id);
            if(!$entry || !$cash->markPaid((int) $id, $date, $method)){
                $this->flash("Esta conta não existe ou já foi paga.", $back);
            }

            Audit::log("caixa_pago", (int) $id, ($entry['kind'] == "entrada" ? "Recebido " : "Pago ")."R$ ".number_format($entry['amount'], 2, ",", ".")." · ".CashFlow::categoryLabel($entry['kind'], $entry['category']).($entry['description'] !== "" ? " · ".$entry['description'] : ""));
            $this->ok(($entry['kind'] == "entrada" ? "Recebimento" : "Pagamento")." registrado.", $back);
        }

        public function caixaApagar($id = ""){
            $this->cashGuard();
            $back = $this->cashBack();

            $cash = new CashFlow();
            $entry = $cash->get((int) $id);
            if(!$entry){
                $this->flash("Lançamento não encontrado.", $back);
            }

            $removed = $cash->delete((int) $id, !empty($_POST['future']));
            Audit::log("caixa_apagado", (int) $id, ($entry['kind'] == "entrada" ? "Entrada " : "Saída ")."R$ ".number_format($entry['amount'], 2, ",", ".")." · ".CashFlow::categoryLabel($entry['kind'], $entry['category']).($entry['description'] !== "" ? " · ".$entry['description'] : "").($removed > 1 ? " (+".($removed - 1)." parcela(s) seguintes)" : ""));
            $this->ok($removed > 1 ? $removed." lançamentos apagados." : "Lançamento apagado.", $back);
        }

        // Saldo inicial: quanto havia no caixa/conta numa data
        public function caixaSaldo(){
            $this->cashGuard();
            $back = $this->cashBack();

            $value = isset($_POST['value']) ? (string) $_POST['value'] : "";
            $negative = strpos($value, "-") !== false;
            $digits = preg_replace("/\D/", "", $value);
            $amount = ($digits === "" ? 0 : ((int) $digits) / 100) * ($negative ? -1 : 1);
            $date = isset($_POST['date']) ? (string) $_POST['date'] : "";

            if(!$this->validDate($date) || $date > date("Y-m-d")){
                $this->flash("Informe a data do saldo inicial (hoje ou antes).", $back);
            }

            (new Setting())->save($_SESSION['id'], ["cash_opening" => number_format($amount, 2, ".", ""), "cash_opening_date" => $date]);
            Audit::log("caixa_saldo", null, "R$ ".number_format($amount, 2, ",", ".")." em ".date("d/m/Y", strtotime($date)));
            $this->ok("Saldo inicial salvo.", $back);
        }

        // Filial do financeiro: escolhida no filtro, ou a única que a pessoa acessa
        private function branchFilter(){
            $filter = Branch::reportFilter();
            return $filter === null ? Branch::current() : $filter;
        }

        private function cashToken(){
            if(empty($_SESSION['cash_csrf'])){
                $_SESSION['cash_csrf'] = bin2hex(random_bytes(32));
            }
            return $_SESSION['cash_csrf'];
        }

        private function cashGuard(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("financeiro", "/painel");
            Module::require("financeiro");

            if($_SERVER['REQUEST_METHOD'] !== "POST" || !isset($_POST['csrf_token']) || !is_string($_POST['csrf_token'])
                || empty($_SESSION['cash_csrf']) || !hash_equals($_SESSION['cash_csrf'], $_POST['csrf_token'])){
                $this->flash("O formulário expirou. Tente de novo.", "/financeiro/caixa");
            }
        }

        // Volta para o mesmo período que estava aberto
        private function cashBack(){
            $query = isset($_POST['back']) ? (string) $_POST['back'] : "";
            return "/financeiro/caixa".(preg_match("/^\?[a-z0-9=&_-]*$/i", $query) ? $query : "");
        }

        private function validDate($date){
            $parsed = DateTime::createFromFormat("Y-m-d", (string) $date);
            return $parsed && $parsed->format("Y-m-d") === $date;
        }

        private function ok($text, $location){
            $_SESSION['message'] = ["status" => "success", "text" => $text];
            header("Location: ".$location);
            exit();
        }

        public function limparFiltros() {
            header("Location: /financeiro");
        }

        // Período escolhido: atalhos (?periodo=7dias) ou datas (?inicio=...&fim=...)
        private function period($back){
            $today = date("Y-m-d");

            $presets = [
                "hoje" => ["Hoje", $today, $today],
                "7dias" => ["Últimos 7 dias", date("Y-m-d", strtotime("-6 days")), $today],
                "mes" => ["Este mês", date("Y-m-01"), $today],
                "mes_passado" => ["Mês passado", date("Y-m-01", strtotime("first day of last month")), date("Y-m-t", strtotime("last day of last month"))],
                "ano" => ["Este ano", date("Y-01-01"), $today]
            ];

            $period = isset($_GET['periodo']) && isset($presets[$_GET['periodo']]) ? $_GET['periodo'] : "mes";
            $start = $presets[$period][1];
            $end = $presets[$period][2];

            $valid = function($date){
                $parsed = DateTime::createFromFormat("Y-m-d", (string) $date);
                return $parsed && $parsed->format("Y-m-d") === $date;
            };

            if(isset($_GET['inicio'], $_GET['fim'])){
                if(!$valid($_GET['inicio']) || !$valid($_GET['fim'])){
                    $this->flash("Informe as duas datas do período.", $back);
                }

                if($_GET['inicio'] > $_GET['fim']){
                    $this->flash("A data inicial não pode ser maior do que a data final.", $back);
                }

                $start = $_GET['inicio'];
                $end = min($_GET['fim'], $today);
                $period = "personalizado";

                if($start > $end){
                    $start = $end;
                }
            }

            return [
                "presets" => $presets,
                "period" => $period,
                "start" => $start,
                "end" => $end,
                "periodLabel" => $period == "personalizado"
                    ? date("d/m/Y", strtotime($start))." a ".date("d/m/Y", strtotime($end))
                    : $presets[$period][0]
            ];
        }

        private function flash($text, $location = "/financeiro"){
            $_SESSION['message'] = ["status" => "error", "text" => $text];
            header("Location: ".$location);
            exit();
        }
    }
?>
