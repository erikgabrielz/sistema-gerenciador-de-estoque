<?php
    // Caixa do dia (abertura, sangria/suprimento, fechamento) e PDV de balcão
    class caixaController extends Controller{

        private function guard($post = false){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            if($post){
                if($_SERVER['REQUEST_METHOD'] !== "POST" || !isset($_POST['csrf_token']) || !is_string($_POST['csrf_token'])
                    || empty($_SESSION['caixa_csrf']) || !hash_equals($_SESSION['caixa_csrf'], $_POST['csrf_token'])){
                    $this->flash("error", "O formulário expirou. Tente de novo.", "/caixa");
                }
            }
        }

        private function token(){
            if(empty($_SESSION['caixa_csrf'])){
                $_SESSION['caixa_csrf'] = bin2hex(random_bytes(32));
            }
            return $_SESSION['caixa_csrf'];
        }

        private function money($value){
            $raw = preg_replace("/\D/", "", (string) $value);
            return $raw === "" ? 0 : ((int) $raw) / 100;
        }

        private function brl($value){
            return "R$ ".number_format((float) $value, 2, ",", ".");
        }

        // ---------- Caixa do dia ----------

        public function index(){
            $this->guard();
            Module::require("financeiro");

            $cash = new CashSession();
            $data['session'] = $cash->current();
            $data['summary'] = $data['session'] ? $cash->summary($data['session']) : null;
            $history = $cash->history(1);
            $data['last'] = !$data['session'] && !empty($history) ? $history[0] : null;
            $data['csrfToken'] = $this->token();
            $data['title'] = "Caixa - ".APP_NAME;
            $this->loadView("caixa/index", $data);
        }

        public function abrir(){
            $this->guard(true);
            Module::require("financeiro");

            $amount = $this->money(isset($_POST['opening']) ? $_POST['opening'] : "");
            $id = (new CashSession())->open($amount);
            if(!$id){
                $this->flash("error", "O caixa já está aberto.", "/caixa");
            }

            Audit::log("caixa_aberto", $id, "Troco inicial ".$this->brl($amount));
            $this->flash("success", "Caixa aberto com ".$this->brl($amount)." de troco.", "/caixa");
        }

        public function movimento(){
            $this->guard(true);
            Module::require("financeiro");

            $cash = new CashSession();
            $session = $cash->current();
            $type = isset($_POST['type']) && in_array($_POST['type'], ["sangria", "suprimento"]) ? $_POST['type'] : "";
            $amount = $this->money(isset($_POST['amount']) ? $_POST['amount'] : "");
            $reason = trim(isset($_POST['reason']) ? (string) $_POST['reason'] : "");

            if(!$session){
                $this->flash("error", "Abra o caixa primeiro.", "/caixa");
            }
            if($type === "" || $amount <= 0){
                $this->flash("error", "Informe o tipo e o valor.", "/caixa");
            }
            if($type == "sangria" && $amount > $cash->summary($session)['expected_cash'] + 0.001){
                $this->flash("error", "A sangria (".$this->brl($amount).") é maior que o dinheiro esperado na gaveta.", "/caixa");
            }

            $cash->addMove($session['id'], $type, $amount, $reason);
            Audit::log("caixa_movimento", (int) $session['id'], ucfirst($type)." ".$this->brl($amount).($reason !== "" ? " · ".$reason : ""));
            $this->flash("success", ucfirst($type)." de ".$this->brl($amount)." registrada.", "/caixa");
        }

        public function fechar(){
            $this->guard(true);
            Module::require("financeiro");

            $cash = new CashSession();
            $session = $cash->current();
            if(!$session){
                $this->flash("error", "Não há caixa aberto.", "/caixa");
            }

            $counted = ["dinheiro" => round($this->money(isset($_POST['counted_dinheiro']) ? $_POST['counted_dinheiro'] : ""), 2)];
            foreach(array_keys(Payment::METHODS) as $method){
                if($method !== "dinheiro" && isset($_POST['counted_'.$method]) && trim($_POST['counted_'.$method]) !== ""){
                    $counted[$method] = round($this->money($_POST['counted_'.$method]), 2);
                }
            }

            $difference = $cash->close($session, $counted, trim(isset($_POST['notes']) ? (string) $_POST['notes'] : ""));
            if($difference === null){
                $this->flash("error", "Não foi possível fechar o caixa.", "/caixa");
            }

            $text = abs($difference) < 0.005 ? "Caixa fechado e conferido: bateu certinho." : ($difference > 0 ? "Caixa fechado com sobra de ".$this->brl($difference)."." : "Caixa fechado com falta de ".$this->brl(abs($difference)).".");
            Audit::log("caixa_fechado", (int) $session['id'], "Contado em dinheiro ".$this->brl($counted['dinheiro'])." · diferença ".$this->brl($difference));
            $this->flash(abs($difference) < 0.005 ? "success" : "error", $text, Access::can("financeiro") ? "/caixa/sessao/".(int) $session['id'] : "/caixa");
        }

        public function historico(){
            $this->guard();
            Module::require("financeiro");
            Access::require("financeiro", "/caixa");

            $data['sessions'] = (new CashSession())->history(90);
            $data['title'] = "Histórico do caixa - ".APP_NAME;
            $this->loadView("caixa/history", $data);
        }

        public function sessao($id = ""){
            $this->guard();
            Module::require("financeiro");
            Access::require("financeiro", "/caixa");

            $cash = new CashSession();
            $session = $cash->get((int) $id);
            if(!$session){
                $this->flash("error", "Caixa não encontrado.", "/caixa/historico");
            }

            $data['session'] = $session;
            $data['summary'] = $cash->summary($session);
            $data['title'] = "Caixa #".(int) $id." - ".APP_NAME;
            $this->loadView("caixa/session", $data);
        }

        // ---------- PDV ----------

        public function pdv(){
            $this->guard();
            Module::require("estoque");

            $stock = (new Stock())->getStock("", $_SESSION['id']) ?: [];
            $data['items'] = array_values(array_map(function($item){
                return [
                    "id" => (int) $item['id'],
                    "name" => trim($item['category']." ".$item['product']),
                    "detail" => implode(" · ", array_filter([$item['brand'], $item['type'], $item['extra']], function($v){ return $v && !preg_match("/^(n.{1,3}o se aplica|nenhum)$/iu", trim($v)); })),
                    "price" => (float) ($item['sale_price'] !== null ? $item['sale_price'] : $item['price']),
                    "has_price" => $item['sale_price'] !== null,
                    "quantity" => (int) $item['quantity']
                ];
            }, $stock));

            $clients = (new Client())->getClient("", $_SESSION['id']) ?: [];
            $data['clients'] = array_map(function($c){ return ["id" => (int) $c['id'], "name" => $c['name'], "phone" => $c['phone'], "cpf" => $c['cpf']]; }, $clients);
            $data['session'] = (new CashSession())->current();
            $data['recent'] = (new PosSale())->recent(15);
            $data['csrfToken'] = $this->token();
            $data['preselect'] = isset($_GET['item']) ? (int) $_GET['item'] : 0;
            $data['title'] = "PDV - ".APP_NAME;
            $this->loadView("caixa/pdv", $data);
        }

        public function vender(){
            $this->guard(true);
            Module::require("estoque");

            $raw = json_decode(isset($_POST['items']) ? (string) $_POST['items'] : "[]", true);
            $items = [];
            foreach(is_array($raw) ? $raw : [] as $row){
                $id = (int) ($row['id'] ?? 0);
                $qty = (int) ($row['quantity'] ?? 0);
                $price = round((float) ($row['price'] ?? 0), 2);
                if($id > 0 && $qty > 0 && $qty <= 999 && $price >= 0){
                    // Mesmo item duas vezes: soma
                    $key = $id."|".$price;
                    if(isset($items[$key])) $items[$key]['quantity'] += $qty;
                    else $items[$key] = ["stock_id" => $id, "quantity" => $qty, "unit_price" => $price];
                }
            }
            $items = array_values($items);

            if(empty($items)){
                $this->flash("error", "Adicione pelo menos um item.", "/caixa/pdv");
            }
            if(Payment::blockedByClosedCash()){
                $this->flash("error", "Abra o caixa do dia antes de vender.", "/caixa/pdv");
            }

            $client = isset($_POST['client']) ? (int) $_POST['client'] : 0;
            if($client > 0 && empty((new Client())->getClient($client, $_SESSION['id']))){
                $client = 0;
            }

            $lines = Payment::parseLines(
                isset($_POST['pay_method']) ? (array) $_POST['pay_method'] : [],
                isset($_POST['pay_amount']) ? (array) $_POST['pay_amount'] : [],
                isset($_POST['pay_installments']) ? (array) $_POST['pay_installments'] : []
            );

            $result = (new PosSale())->create($items, $this->money(isset($_POST['discount']) ? $_POST['discount'] : ""), $client, $lines, trim(isset($_POST['notes']) ? (string) $_POST['notes'] : ""));
            if(!is_int($result)){
                $this->flash("error", $result, "/caixa/pdv");
            }

            $sale = (new PosSale())->get($result);
            Audit::log("pdv_venda", $result, count($sale['items'])." item(ns) · ".$this->brl($sale['total'])." · ".Payment::describe($lines));
            $_SESSION['pdv_last'] = $result;
            $this->flash("success", "Venda #".$result." registrada: ".$this->brl($sale['total']).".", "/caixa/pdv");
        }

        public function recibo($id = ""){
            $this->guard();
            $sale = (new PosSale())->get((int) $id);
            if(!$sale){
                $this->flash("error", "Venda não encontrada.", "/caixa/pdv");
            }
            $data['sale'] = $sale;
            $title = "Recibo #".(int) $id;
            require("views/caixa/receipt.php");
        }

        public function cancelarVenda($id = ""){
            $this->guard(true);
            Access::require("estornar", "/caixa/pdv");

            $reason = trim(isset($_POST['reason']) ? (string) $_POST['reason'] : "");
            if($reason === ""){
                $this->flash("error", "Informe o motivo do cancelamento.", "/caixa/pdv");
            }

            $sale = (new PosSale())->cancel((int) $id, $reason);
            if(!$sale){
                $this->flash("error", "Venda não encontrada ou já cancelada.", "/caixa/pdv");
            }

            Audit::log("pdv_cancelada", (int) $id, $this->brl($sale['total'])." · ".$reason);
            $this->flash("success", "Venda #".(int) $id." cancelada. Os itens voltaram para o estoque.", "/caixa/pdv");
        }

        private function flash($status, $text, $location){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: ".$location);
            exit();
        }
    }
?>
