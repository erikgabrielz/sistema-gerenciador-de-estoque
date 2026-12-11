<?php
    // Filiais: cadastro, troca de filial de trabalho e transferência de peças
    class filiaisController extends Controller{

        private function login(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            if(empty($_SESSION['branch_csrf'])) $_SESSION['branch_csrf'] = bin2hex(random_bytes(32));
        }

        private function checkPost($back){
            if($_SERVER['REQUEST_METHOD'] !== "POST" || !isset($_POST['csrf_token']) || !hash_equals($_SESSION['branch_csrf'], (string) $_POST['csrf_token'])){
                $this->flash("error", "O formulário expirou. Tente de novo.", $back);
            }
        }

        public function index(){
            $this->login();
            Access::require("filiais", "/configuracoes");
            Module::require("filiais");

            $model = new Branch();
            $data['branches'] = $model->forStore($_SESSION['id']);
            $data['stats'] = $model->stats($_SESSION['id']);
            $data['hasModule'] = Module::has("filiais");
            $data['module'] = (new Subscription())->module("filiais");
            $data['csrfToken'] = $_SESSION['branch_csrf'];
            $data['title'] = "Filiais - ".APP_NAME;
            $this->loadView("branches/index", $data);
        }

        public function salvar($id = ""){
            $this->login();
            Access::require("filiais", "/configuracoes");
            Module::require("filiais");
            $this->checkPost("/filiais");

            $get = function($k, $max){ return mb_substr(trim(preg_replace("/\s+/", " ", (string) ($_POST[$k] ?? ""))), 0, $max); };
            $data = ["name" => $get("name", 80), "document" => $get("document", 30), "phone" => $get("phone", 30), "address" => $get("address", 200)];
            if(mb_strlen($data['name']) < 2){
                $this->flash("error", "Informe o nome da filial.", "/filiais");
            }

            $model = new Branch();
            if($id){
                if(!$model->get((int) $id)) $this->flash("error", "Filial não encontrada.", "/filiais");
                $model->save((int) $id, $data);
                Audit::log("filial", (int) $id, "Editou a filial ".$data['name']);
                $this->flash("success", "Filial ".htmlspecialchars($data['name'])." salva.", "/filiais");
            }

            if(!Module::has("filiais")){
                $this->flash("error", "Para ter mais de uma unidade, ative o módulo Filiais em Plano e módulos.", "/filiais");
            }
            foreach($model->forStore($_SESSION['id']) as $b){
                if(mb_strtolower($b['name']) === mb_strtolower($data['name'])) $this->flash("error", "Já existe uma filial com esse nome.", "/filiais");
            }

            $new = $model->save(0, $data);
            Audit::log("filial", $new, "Criou a filial ".$data['name']);
            $this->flash("success", "Filial ".htmlspecialchars($data['name'])." criada. Troque para ela no menu do topo para cadastrar o estoque, ou transfira peças de outra filial.".(Subscription::isAdminStore($_SESSION['id']) ? "" : " A mensalidade do módulo passa a contar esta filial na próxima fatura."), "/filiais");
        }

        public function situacao($id = ""){
            $this->login();
            Access::require("filiais", "/configuracoes");
            Module::require("filiais");
            $this->checkPost("/filiais");

            $model = new Branch();
            $branch = $model->get((int) $id);
            if(!$branch || (int) $branch['is_main'] === 1){
                $this->flash("error", "A matriz não pode ser desativada.", "/filiais");
            }

            $active = !empty($_POST['active']);
            if(!$active){
                $stats = $model->stats($_SESSION['id'])[(int) $id];
                if((int) $stats['cash_open'] > 0) $this->flash("error", "Feche o caixa da filial antes de desativar.", "/filiais");
                if((int) $stats['open_orders'] > 0) $this->flash("error", "A filial tem ".(int) $stats['open_orders']." O.S em aberto. Finalize ou entregue antes de desativar.", "/filiais");
                if((int) $stats['units'] > 0) $this->flash("error", "A filial ainda tem ".(int) $stats['units']." peça(s) no estoque. Transfira para outra filial antes de desativar.", "/filiais");
            }elseif(!Module::has("filiais")){
                $this->flash("error", "Ative o módulo Filiais para reativar esta unidade.", "/filiais");
            }

            $model->setActive((int) $id, $active);
            Audit::log("filial", (int) $id, ($active ? "Reativou" : "Desativou")." a filial ".$branch['name']);
            $this->flash("success", "Filial ".htmlspecialchars($branch['name'])." ".($active ? "reativada" : "desativada. Os dados continuam guardados").".", "/filiais");
        }

        // Troca a filial de trabalho (menu do topo)
        public function trocar(){
            $this->login();
            $id = (int) ($_POST['branch'] ?? 0);
            if(Branch::canUse($id)){
                $_SESSION['branch_id'] = $id;
                $_SESSION['message'] = ["status" => "success", "text" => "Agora você está na filial ".htmlspecialchars(Branch::name($id))."."];
            }
            $back = isset($_SERVER['HTTP_REFERER']) ? parse_url($_SERVER['HTTP_REFERER'], PHP_URL_PATH) : "/painel";
            // Páginas de um registro específico podem não existir na outra filial
            if(!$back || preg_match("#/(edit|ver|sessao|recibo)/#", $back)) $back = "/painel";
            header("Location: ".$back);
        }

        // ---------- Transferência ----------

        public function transferir(){
            $this->login();
            Module::require("estoque");
            Access::require("estoque_editar", "/");
            if(!Branch::multiple()){
                $this->flash("error", "Você precisa de pelo menos duas filiais para transferir peças.", "/");
            }

            $stock = (new Stock())->getStock("", $_SESSION['id']) ?: [];
            $data['items'] = array_values(array_map(function($i){
                return ["id" => (int) $i['id'], "name" => trim($i['category']." ".$i['product']." ".$i['brand']), "quantity" => (int) $i['quantity']];
            }, array_filter($stock, function($i){ return (int) $i['quantity'] > 0; })));
            $data['destinations'] = array_values(array_filter(Branch::accessible(), function($b){ return (int) $b['id'] !== Branch::current(); }));
            $data['current'] = Branch::currentData();
            $data['transfers'] = (new Branch())->transfers(30);
            $data['csrfToken'] = $_SESSION['branch_csrf'];
            $data['preselect'] = isset($_GET['item']) ? (int) $_GET['item'] : 0;
            $data['title'] = "Transferir peças - ".APP_NAME;
            $this->loadView("branches/transfer", $data);
        }

        public function transferirSalvar(){
            $this->login();
            Module::require("estoque");
            Access::require("estoque_editar", "/");
            $this->checkPost("/filiais/transferir");

            $raw = json_decode((string) ($_POST['items'] ?? "[]"), true);
            $items = [];
            foreach(is_array($raw) ? $raw : [] as $row){
                $id = (int) ($row['id'] ?? 0); $qty = (int) ($row['quantity'] ?? 0);
                if($id > 0 && $qty > 0 && $qty <= 10000) $items[] = ["stock_id" => $id, "quantity" => $qty];
            }
            if(empty($items)) $this->flash("error", "Escolha as peças e a quantidade.", "/filiais/transferir");

            $to = (int) ($_POST['to'] ?? 0);
            $result = (new Branch())->transfer($to, $items, trim((string) ($_POST['notes'] ?? "")));
            if(!is_int($result)) $this->flash("error", $result, "/filiais/transferir");

            $units = array_sum(array_column($items, "quantity"));
            Audit::log("estoque_transferencia", $result, $units." unidade(s) de ".Branch::name(Branch::current())." para ".Branch::name($to));
            $this->flash("success", "Transferência #".$result." feita: ".$units." unidade(s) foram para ".htmlspecialchars(Branch::name($to)).".", "/filiais/transferir");
        }

        private function flash($status, $text, $location){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: ".$location);
            exit();
        }
    }
?>
