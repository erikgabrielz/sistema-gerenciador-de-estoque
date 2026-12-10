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
            $data['title'] = "Financeiro - ".APP_NAME;

            $this->loadView("finance/finance", $data);
        }

        // Relatórios: /financeiro/relatorios/servicos?periodo=mes
        public function relatorios($type = "faturamento"){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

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
            $data['title'] = self::REPORTS[$type]." - Relatórios - ".APP_NAME;

            $this->loadView("finance/reports", $data);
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
