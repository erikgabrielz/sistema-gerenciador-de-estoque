<?php
    // Painel inicial: resumo do dia e do mês
    class painelController extends Controller{

        public function index(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $order = new Order();

            $data['counts'] = $order->getDashboardCounts();
            $data['ready'] = $order->getDashboardList("ready");
            $data['late'] = $order->getDashboardList("late");
            $data['waiting'] = $order->getDashboardList("waiting");
            $data['chart'] = $order->getMonthlyProfit(6);

            // Mês atual
            $start = date("Y-m-01");
            $end = date("Y-m-d 23:59:59");
            $data['month_services'] = $order->getProfit($start, $end);

            $sale = new Sale();
            $data['month_sales'] = $sale->getSale($start, $end);

            // Estoque baixo: até o limite definido nas configurações
            $limit = (int) Setting::get("low_stock_limit");
            $stock = new Stock();
            $items = $stock->getStock("", $_SESSION['id']);
            $items = empty($items) ? [] : $items;
            $low = array_filter($items, function($item) use ($limit){ return $item['quantity'] <= $limit; });
            usort($low, function($a, $b){ return $a['quantity'] - $b['quantity']; });
            $data['low_stock'] = array_slice($low, 0, 8);
            $data['low_stock_total'] = count($low);

            $data['title'] = "Painel - ".APP_NAME;
            $this->loadView("dashboard/dashboard", $data);
        }
    }
?>
