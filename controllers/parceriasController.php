<?php
    // Parcerias de estoque: liberar a consulta do estoque para outra empresa e ver o estoque de quem liberou
    class parceriasController extends Controller{

        private function login(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            if(empty($_SESSION['partner_csrf'])) $_SESSION['partner_csrf'] = bin2hex(random_bytes(32));
        }

        private function owner(){
            $this->login();
            Access::require("parcerias", "/parcerias");
            if($_SERVER['REQUEST_METHOD'] !== "POST" || !hash_equals($_SESSION['partner_csrf'], (string) ($_POST['csrf_token'] ?? ""))){
                $this->flash("error", "O formulário expirou. Tente de novo.");
            }
        }

        private function options(){
            $valid = array_map(function($b){ return (int) $b['id']; }, (new Branch())->forStore($_SESSION['id'], true));
            $chosen = array_values(array_intersect($valid, array_map("intval", (array) ($_POST['branches'] ?? []))));
            return [
                "branches" => empty($chosen) || count($chosen) === count($valid) ? "" : implode(",", $chosen),
                "show_quantity" => !empty($_POST['show_quantity']) ? 1 : 0,
                "show_price" => !empty($_POST['show_price']) ? 1 : 0,
                "allow_use" => !empty($_POST['allow_use']) ? 1 : 0,
                "note" => mb_substr(trim((string) ($_POST['note'] ?? "")), 0, 200)
            ];
        }

        public function index(){
            $this->login();
            $model = new Partnership();
            $data['received'] = $model->received($_SESSION['id']);
            $data['isOwner'] = Access::can("parcerias");
            if($data['isOwner']){
                $data['code'] = $model->code($_SESSION['id']);
                $data['given'] = $model->given($_SESSION['id']);
                $data['usedByPartners'] = $model->usedByPartners($_SESSION['id']);
                $data['branches'] = (new Branch())->forStore($_SESSION['id'], true);
                $data['canShare'] = Module::has("estoque");
            }
            $data['csrfToken'] = $_SESSION['partner_csrf'];
            $data['title'] = "Parcerias - ".APP_NAME;
            $this->loadView("partners/index", $data);
        }

        public function liberar(){
            $this->owner();
            if(!Module::has("estoque")){
                $this->flash("error", "Para liberar o seu estoque, o módulo Estoque e PDV precisa estar ativo.");
            }
            $model = new Partnership();
            $partner = $model->storeByCode($_POST['code'] ?? "");
            if(!$partner){
                $this->flash("error", "Código não encontrado. Peça para a outra empresa o código que aparece na tela de Parcerias dela.");
            }
            if($partner === (int) $_SESSION['id']){
                $this->flash("error", "Esse é o código da sua própria empresa.");
            }
            $id = $model->grant($_SESSION['id'], $partner, $this->options());
            $name = Setting::get("store_name", $partner);
            Audit::log("parceria", $id, "Liberou a consulta do estoque para ".$name);
            Audit::log("parceria", $id, Setting::get("store_name")." liberou o estoque para consulta", $partner, Access::userId());
            $this->flash("success", "Pronto! ".htmlspecialchars($name)." já pode consultar o seu estoque (somente leitura, sem custo).");
        }

        public function salvar($id = ""){
            $this->owner();
            $model = new Partnership();
            $p = $model->get((int) $id);
            if(!$p || (int) $p['owner_store'] !== (int) $_SESSION['id']){
                $this->flash("error", "Parceria não encontrada.");
            }
            $model->update($p['id'], $_SESSION['id'], $this->options());
            Audit::log("parceria", (int) $id, "Alterou o que ".Setting::get("store_name", $p['partner_store'])." vê do estoque");
            $this->flash("success", "Parceria atualizada.");
        }

        public function revogar($id = ""){
            $this->login();
            Access::require("parcerias", "/parcerias");
            if($_SERVER['REQUEST_METHOD'] !== "POST" || !hash_equals($_SESSION['partner_csrf'], (string) ($_POST['csrf_token'] ?? ""))){
                $this->flash("error", "O formulário expirou. Tente de novo.");
            }
            $model = new Partnership();
            $p = $model->get((int) $id);
            if(!$p || !$model->revoke($p['id'], $_SESSION['id'])){
                $this->flash("error", "Parceria não encontrada.");
            }
            $mine = (int) $p['owner_store'] === (int) $_SESSION['id'];
            $other = $mine ? $p['partner_store'] : $p['owner_store'];
            Audit::log("parceria", (int) $id, $mine ? "Cortou o acesso de ".Setting::get("store_name", $other)." ao estoque" : "Removeu a parceria com ".Setting::get("store_name", $other));
            Audit::log("parceria", (int) $id, $mine ? Setting::get("store_name")." cortou o acesso ao estoque dela" : Setting::get("store_name")." deixou de consultar o seu estoque", $other, Access::userId());
            $this->flash("success", $mine ? "Acesso cortado na hora." : "Parceria removida.");
        }

        public function novoCodigo(){
            $this->owner();
            $code = (new Partnership())->newCode($_SESSION['id']);
            Audit::log("parceria", null, "Gerou um novo código de parceria");
            $this->flash("success", "Novo código: ".$code.". O código antigo não funciona mais (parcerias já feitas continuam).");
        }

        // Consulta do estoque de um parceiro (qualquer pessoa da equipe)
        public function estoque($id = ""){
            $this->login();
            $model = new Partnership();
            $p = $model->get((int) $id);
            if(!$p || (int) $p['partner_store'] !== (int) $_SESSION['id'] || $p['status'] !== "ativa"){
                $this->flash("error", "Esta parceria não existe mais ou o acesso foi cortado.");
            }
            $data['partnership'] = $p;
            $data['partner'] = (new Setting())->getAll($p['owner_store']);
            $data['items'] = $model->stock($p);
            $data['title'] = "Estoque de ".$data['partner']['store_name']." - ".APP_NAME;
            $this->loadView("partners/stock", $data);
        }

        private function flash($status, $text, $location = "/parcerias"){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: ".$location);
            exit();
        }
    }
?>
