<?php
    // Compras de mercadoria e lista de reposição
    class comprasController extends Controller{

        private function guard(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            Module::require("estoque");
            Access::require("estoque_editar", "/");
        }

        public function index(){
            $this->guard();
            $data['restock'] = (new Stock())->toRestock((int) Setting::get("low_stock_limit"));
            $data['purchases'] = (new StockPurchase())->recent(40);
            $data['title'] = "Compras e reposição - ".APP_NAME;
            $this->loadView("purchases/index", $data);
        }

        public function nova(){
            $this->guard();
            $stock = (new Stock())->getStock("", $_SESSION['id']) ?: [];
            $data['items'] = array_map(function($item){
                return ["id" => (int) $item['id'], "name" => trim($item['category']." ".$item['product']." ".$item['brand'].($item['type'] && !preg_match("/^n.{1,3}o se aplica$/iu", $item['type']) ? " · ".$item['type'] : "")), "cost" => (float) $item['price'], "quantity" => (int) $item['quantity'], "supplier" => (int) $item['supplier_id']];
            }, $stock);
            $data['suppliers'] = (new Supplier())->forStore() ?: [];

            // Pré-seleção: ?item=10 ou ?itens=10,11 (vindo da lista de reposição)
            $ids = [];
            if(isset($_GET['item'])) $ids[] = (int) $_GET['item'];
            if(isset($_GET['itens'])) $ids = array_merge($ids, array_map("intval", explode(",", $_GET['itens'])));
            $restock = [];
            foreach((new Stock())->toRestock((int) Setting::get("low_stock_limit")) as $row){
                $restock[(int) $row['id']] = max(1, (int) $row['minimum'] * 2 - (int) $row['quantity']);
            }
            $data['preselect'] = array_values(array_map(function($id) use ($restock){ return ["id" => $id, "quantity" => $restock[$id] ?? 1]; }, array_unique(array_filter($ids))));
            $data['csrfToken'] = $this->token();
            $data['title'] = "Registrar compra - ".APP_NAME;
            $this->loadView("purchases/new", $data);
        }

        public function salvar(){
            $this->guard();
            if($_SERVER['REQUEST_METHOD'] !== "POST" || !isset($_POST['csrf_token']) || empty($_SESSION['compras_csrf']) || !hash_equals($_SESSION['compras_csrf'], (string) $_POST['csrf_token'])){
                $this->flash("error", "O formulário expirou. Tente de novo.", "/compras/nova");
            }

            $raw = json_decode(isset($_POST['items']) ? (string) $_POST['items'] : "[]", true);
            $items = [];
            foreach(is_array($raw) ? $raw : [] as $row){
                $id = (int) ($row['id'] ?? 0); $qty = (int) ($row['quantity'] ?? 0); $cost = round((float) ($row['cost'] ?? 0), 2);
                if($id > 0 && $qty > 0 && $qty <= 10000 && $cost >= 0){
                    $items[] = ["stock_id" => $id, "quantity" => $qty, "unit_cost" => $cost];
                }
            }
            if(empty($items)){
                $this->flash("error", "Adicione pelo menos um item com quantidade.", "/compras/nova");
            }

            $date = isset($_POST['date']) ? (string) $_POST['date'] : date("Y-m-d");
            $valid = DateTime::createFromFormat("Y-m-d", $date);
            if(!$valid || $valid->format("Y-m-d") !== $date || $date > date("Y-m-d")){
                $this->flash("error", "Data da compra inválida.", "/compras/nova");
            }

            $paid = !empty($_POST['paid']);
            $method = isset($_POST['method']) && isset(CashFlow::METHODS[$_POST['method']]) ? $_POST['method'] : "";
            $due = isset($_POST['due_date']) ? (string) $_POST['due_date'] : "";
            if($paid && $method === ""){
                $this->flash("error", "Escolha como foi pago.", "/compras/nova");
            }
            if(!$paid){
                $validDue = DateTime::createFromFormat("Y-m-d", $due);
                if(!$validDue || $validDue->format("Y-m-d") !== $due){
                    $this->flash("error", "Informe o vencimento do pagamento.", "/compras/nova");
                }
            }

            $supplier = isset($_POST['supplier']) ? (int) $_POST['supplier'] : 0;
            if($supplier && !(new Supplier())->canUse($supplier)){
                $supplier = 0;
            }

            $id = (new StockPurchase())->create($supplier, trim(isset($_POST['invoice']) ? (string) $_POST['invoice'] : ""), $date, $items, ["paid" => $paid, "method" => $method, "due_date" => $due], trim(isset($_POST['notes']) ? (string) $_POST['notes'] : ""));
            if(!is_int($id)){
                $this->flash("error", $id, "/compras/nova");
            }

            $purchase = (new StockPurchase())->get($id);
            Audit::log("estoque_compra", $id, count($purchase['items'])." item(ns) · R$ ".number_format($purchase['total'], 2, ",", ".").($paid ? " · pago" : " · vence ".date("d/m/Y", strtotime($due))));
            $this->flash("success", "Compra #".$id." registrada: estoque atualizado e R$ ".number_format($purchase['total'], 2, ",", ".")." lançado ".($paid ? "como pago" : "em contas a pagar")." no fluxo de caixa.", "/compras/ver/".$id);
        }

        public function ver($id = ""){
            $this->guard();
            $purchase = (new StockPurchase())->get((int) $id);
            if(!$purchase){
                $this->flash("error", "Compra não encontrada.", "/compras");
            }
            $data['purchase'] = $purchase;
            $data['title'] = "Compra #".(int) $id." - ".APP_NAME;
            $this->loadView("purchases/view", $data);
        }

        private function token(){
            if(empty($_SESSION['compras_csrf'])) $_SESSION['compras_csrf'] = bin2hex(random_bytes(32));
            return $_SESSION['compras_csrf'];
        }

        private function flash($status, $text, $location){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: ".$location);
            exit();
        }
    }
?>
