<?php
    // Painel do administrador do sistema (você): lojas, módulos, preços e faturas
    class adminController extends Controller{

        private function guard($post = false){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            if((int) ($_SESSION['level'] ?? 0) !== 1){
                header("Location: /painel");
                exit();
            }
            if(empty($_SESSION['admin_csrf'])){
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            }
            if($post && ($_SERVER['REQUEST_METHOD'] !== "POST" || !isset($_POST['csrf_token']) || !hash_equals($_SESSION['admin_csrf'], (string) $_POST['csrf_token']))){
                $this->flash("error", "O formulário expirou. Tente de novo.", "/admin");
            }
        }

        private function view($view, $data, $tab){
            $data['tab'] = $tab;
            $data['unreadNotices'] = (new AdminNotice())->unread();
            $data['csrfToken'] = $_SESSION['admin_csrf'];
            $this->loadView("admin/".$view, $data);
        }

        public function index(){
            $this->guard();
            $sub = new Subscription();
            $sub->generateMonthly();
            $stores = $sub->stores();
            foreach($stores as &$store){
                $store['modules'] = Subscription::isAdminStore($store['id']) ? [] : $sub->storeModules($store['id']);
            }
            $data['stores'] = $stores;
            $data['mrr'] = $sub->mrr();
            $data['open'] = $sub->invoices(null, "aberta");
            $data['requests'] = $sub->pendingRequests();
            $data['swaps'] = class_exists("ModuleAccess") ? (new ModuleAccess())->swapRequests() : [];
            $data['backup'] = $this->lastBackup();
            $data['title'] = "Administração - ".APP_NAME;
            $this->view("stores", $data, "lojas");
        }

        public function loja($id = ""){
            $this->guard();
            $sub = new Subscription();
            $stores = array_values(array_filter($sub->stores(), function($s) use ($id){ return (int) $s['id'] === (int) $id; }));
            if(empty($stores)){
                $this->flash("error", "Loja não encontrada.", "/admin");
            }
            $data['store'] = $stores[0];
            $data['modules'] = $sub->storeModules($id);
            foreach($data['modules'] as $key => &$module){
                $module['quote_total'] = array_sum(array_column($sub->quote($id, $key), "amount"));
            }
            unset($module);
            $data['invoices'] = $sub->invoices($id);
            $data['team'] = (new User())->members($id);
            $data['notices'] = (new AdminNotice())->byStore($id, 30);
            // App de remoção de vírus: computador vinculado à loja
            $data['device'] = null;
            if(class_exists("ModuleAccess")){
                foreach((new ModuleAccess())->usersWithAndroidAccess() as $row){
                    if((int) $row['id'] === (int) $id){ $data['device'] = $row; break; }
                }
            }
            $data['title'] = "Loja #".(int) $id." - Administração";
            $this->view("store", $data, "lojas");
        }

        // Muda o módulo de uma loja: teste até X, ativo, cortesia (grátis) ou cancelado
        public function modulo($store = "", $key = ""){
            $this->guard(true);
            $sub = new Subscription();
            $status = isset($_POST['status']) ? (string) $_POST['status'] : "";
            if(!isset(Subscription::DEFAULT_MODULES[$key]) && !$sub->module($key)){
                $this->flash("error", "Módulo inválido.", "/admin/loja/".(int) $store);
            }

            if($status == "approve"){
                $result = $sub->approve((int) $store, $key);
                $this->flash($result ? "success" : "error", $result ? "Pedido aprovado: módulo ativado".($result['invoice'] ? " e fatura #".$result['invoice']." registrada como paga" : "")."." : "O módulo já está ativo.", "/admin/loja/".(int) $store);
            }

            if($status == "deny"){
                $ok = $sub->cancelRequest((int) $store, $key, true);
                $this->flash($ok ? "success" : "error", $ok ? "Pedido recusado." : "Não há pedido em aberto.", "/admin/loja/".(int) $store);
            }

            if($status == "charge"){
                $result = $sub->activate((int) $store, $key);
                $this->flash($result ? "success" : "error", $result ? "Módulo ativado com cobrança".($result['invoice'] ? " (fatura #".$result['invoice'].")" : "")."." : "O módulo já está ativo.", "/admin/loja/".(int) $store);
            }

            $map = ["trial" => "trial", "active" => "active", "free" => "free", "canceled" => "canceled"];
            if(!isset($map[$status])){
                $this->flash("error", "Situação inválida.", "/admin/loja/".(int) $store);
            }
            $until = null;
            if($status == "trial"){
                $until = isset($_POST['until']) ? (string) $_POST['until'] : "";
                $d = DateTime::createFromFormat("Y-m-d", $until);
                if(!$d || $d->format("Y-m-d") !== $until){
                    $this->flash("error", "Informe até quando vai o teste.", "/admin/loja/".(int) $store);
                }
            }
            $sub->setStatus((int) $store, $key, $map[$status], $until, "pelo administrador");
            $labels = ["trial" => "em teste até ".date("d/m/Y", strtotime((string) $until)), "active" => "ativado (sem gerar fatura)", "free" => "ativado como cortesia", "canceled" => "desativado"];
            $this->flash("success", "Módulo ".($labels[$status] ?? "atualizado").".", "/admin/loja/".(int) $store);
        }

        // App de remoção de vírus: solta o computador vinculado (para usar em outro PC)
        public function liberarComputador($store = ""){
            $this->guard(true);
            $removed = (new ModuleAccess())->releaseDevice((int) $store);
            (new Setting())->save((int) $store, ["antivirus_swap_requested" => ""]);
            AdminNotice::send((int) $store, "antivirus", "dispositivo", "App de remoção de vírus: computador desvinculado".($removed ? "" : " (nenhum estava vinculado)"));
            $this->flash("success", $removed ? "Computador desvinculado. A loja pode entrar no app em outro PC." : "Nenhum computador estava vinculado.", "/admin/loja/".(int) $store);
        }

        // Recusa o pedido de troca: o computador atual continua vinculado
        public function recusarTroca($store = ""){
            $this->guard(true);
            (new Setting())->save((int) $store, ["antivirus_swap_requested" => ""]);
            AdminNotice::send((int) $store, "antivirus", "dispositivo", "App de remoção de vírus: pedido de troca de computador recusado (o computador atual continua vinculado)");
            $this->flash("success", "Pedido de troca recusado. O computador atual continua vinculado.", "/admin/loja/".(int) $store);
        }

        public function avisos(){
            $this->guard();
            $model = new AdminNotice();
            $data['notices'] = $model->latest(200);
            $model->markAllRead();
            $data['title'] = "Avisos - Administração";
            $this->view("notices", $data, "avisos");
        }

        // Sininho do cabeçalho: últimos avisos com as ações que ainda fazem sentido
        public function avisosDados(){
            header("Content-Type: application/json; charset=utf-8");
            header("Cache-Control: no-store, private");
            if(!$this->validLogin() || (int) ($_SESSION['level'] ?? 0) !== 1){
                http_response_code(403);
                echo json_encode(["ok" => false]);
                exit();
            }
            if(empty($_SESSION['admin_csrf'])){
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            }

            $model = new AdminNotice();
            $sub = new Subscription();
            $pending = [];
            foreach($sub->pendingRequests() as $r){
                $pending[(int) $r['store_id']."|".$r['module_key']] = true;
            }
            $swaps = [];
            foreach((new ModuleAccess())->swapRequests() as $w){
                $swaps[(int) $w['store_id']] = true;
            }

            $items = [];
            $done = [];
            foreach($model->latest(30) as $n){
                $store = (int) $n['store_id'];
                $text = preg_replace("/^.*?\(#\d+\): /", "", preg_replace("/ · por [^·]*$/", "", $n['message']));
                $text = preg_replace("/ · libere em Administração > Lojas$/u", "", $text);
                $actions = [];
                $link = "/admin/loja/".$store;

                // Ações só no aviso mais recente de cada pedido ainda em aberto
                if($n['action'] === "troca_pc" && !empty($swaps[$store]) && empty($done["swap".$store]) && strpos($text, "Pediu") === 0){
                    $done["swap".$store] = true;
                    $actions[] = ["label" => "Liberar troca", "url" => "/admin/liberarComputador/".$store, "primary" => true, "confirm" => "Liberar a troca de computador desta loja?"];
                    $actions[] = ["label" => "Recusar", "url" => "/admin/recusarTroca/".$store, "confirm" => "Recusar o pedido de troca? O computador atual continua vinculado."];
                    $link = "/admin/loja/".$store."#app-antivirus";
                }elseif($n['action'] === "request" && $n['module_key'] !== "" && !empty($pending[$store."|".$n['module_key']]) && empty($done["req".$store.$n['module_key']])){
                    $done["req".$store.$n['module_key']] = true;
                    $actions[] = ["label" => "Aprovar (pago)", "url" => "/admin/modulo/".$store."/".$n['module_key'], "fields" => ["status" => "approve"], "primary" => true, "confirm" => "Confirmar o pagamento e ativar o módulo?"];
                    $actions[] = ["label" => "Recusar", "url" => "/admin/modulo/".$store."/".$n['module_key'], "fields" => ["status" => "deny"], "confirm" => "Recusar o pedido do módulo?"];
                }elseif(in_array($n['action'], ["fatura", "bloqueio"]) && preg_match("/Fatura #(\d+)/", $text, $m)){
                    $link = "/admin/fatura/".(int) $m[1];
                }

                $items[] = [
                    "id" => (int) $n['id'],
                    "store" => $n['store_name'] ?: "Loja #".$store,
                    "text" => $text,
                    "when" => date("d/m H:i", strtotime($n['created'])),
                    "actor" => $n['actor_name'],
                    "unread" => empty($n['read_at']),
                    "link" => $link,
                    "actions" => $actions
                ];
            }

            echo json_encode(["ok" => true, "unread" => $model->unread(), "csrf" => $_SESSION['admin_csrf'], "items" => $items], JSON_INVALID_UTF8_SUBSTITUTE);
        }

        public function avisosLidos(){
            header("Content-Type: application/json; charset=utf-8");
            if(!$this->validLogin() || (int) ($_SESSION['level'] ?? 0) !== 1 || $_SERVER['REQUEST_METHOD'] !== "POST"
                || empty($_SESSION['admin_csrf']) || !hash_equals($_SESSION['admin_csrf'], (string) ($_POST['csrf_token'] ?? ""))){
                http_response_code(403);
                echo json_encode(["ok" => false]);
                exit();
            }
            (new AdminNotice())->markAllRead();
            echo json_encode(["ok" => true]);
        }

        // Sininho: apaga todos os avisos (os pedidos em aberto continuam na página de cada loja)
        public function avisosApagar(){
            header("Content-Type: application/json; charset=utf-8");
            if(!$this->validLogin() || (int) ($_SESSION['level'] ?? 0) !== 1 || $_SERVER['REQUEST_METHOD'] !== "POST"
                || empty($_SESSION['admin_csrf']) || !hash_equals($_SESSION['admin_csrf'], (string) ($_POST['csrf_token'] ?? ""))){
                http_response_code(403);
                echo json_encode(["ok" => false]);
                exit();
            }
            $removed = (new AdminNotice())->deleteAll();
            echo json_encode(["ok" => true, "removed" => (int) $removed]);
        }

        // Bloquear / liberar o acesso da loja inteira
        public function acesso($store = ""){
            $this->guard(true);
            if(Subscription::isAdminStore($store)){
                $this->flash("error", "Não dá para bloquear a conta do administrador.", "/admin");
            }
            $active = !empty($_POST['active']) ? 1 : 0;
            (new User())->setStoreStatus((int) $store, $active);
            if(!$active){
                (new Session())->deleteByUser((int) $store);
            }
            $this->flash("success", $active ? "Loja liberada." : "Loja bloqueada: ninguém da equipe consegue entrar.", "/admin/loja/".(int) $store);
        }

        public function faturas(){
            $this->guard();
            $sub = new Subscription();
            $sub->generateMonthly();
            $status = isset($_GET['situacao']) && in_array($_GET['situacao'], ["aberta", "paga", "cancelada"]) ? $_GET['situacao'] : null;
            $data['invoices'] = $sub->invoices(null, $status, 500);
            $data['filter'] = $status;
            $data['title'] = "Faturas - Administração";
            $this->view("invoices", $data, "faturas");
        }

        public function fatura($id = ""){
            $this->guard(true);
            $action = isset($_POST['action']) ? $_POST['action'] : "";
            $sub = new Subscription();
            $invoice = $sub->invoice((int) $id);
            if(!$invoice){
                $this->flash("error", "Fatura não encontrada.", "/admin/faturas");
            }
            $back = isset($_POST['back']) && preg_match("#^/admin[a-z0-9/?=_-]*$#i", $_POST['back']) ? $_POST['back'] : "/admin/faturas";

            if($action == "pagar"){
                $sub->setInvoiceStatus($id, "paga", trim((string) ($_POST['note'] ?? "")));
                $this->flash("success", "Fatura #".(int) $id." marcada como paga. Os módulos da loja foram liberados.", $back);
            }
            if($action == "cancelar"){
                $sub->setInvoiceStatus($id, "cancelada", trim((string) ($_POST['note'] ?? "")));
                $this->flash("success", "Fatura #".(int) $id." cancelada.", $back);
            }
            if($action == "reabrir"){
                $sub->setInvoiceStatus($id, "aberta");
                $this->flash("success", "Fatura #".(int) $id." reaberta.", $back);
            }
            $this->flash("error", "Ação inválida.", $back);
        }

        public function gerar(){
            $this->guard(true);
            $count = (new Subscription())->generateMonthly();
            $this->flash("success", $count > 0 ? $count." fatura(s) do mês gerada(s)." : "Nada novo para faturar agora (as faturas do mês saem a partir do dia ".(int) Setting::get("saas_billing_day", 0).").", "/admin/faturas");
        }

        public function modulos(){
            $this->guard();
            $data['modules'] = (new Subscription())->modules();
            $data['title'] = "Módulos e preços - Administração";
            $this->view("modules", $data, "modulos");
        }

        public function salvarModulo($key = ""){
            $this->guard(true);
            $sub = new Subscription();
            if(!$sub->module($key)){
                $this->flash("error", "Módulo inválido.", "/admin/modulos");
            }
            $money = function($v){ $d = preg_replace("/\D/", "", (string) $v); return $d === "" ? 0 : ((int) $d) / 100; };
            $sub->updateModule($key, [
                "name" => mb_substr(trim((string) ($_POST['name'] ?? "")), 0, 80) ?: $key,
                "description" => mb_substr(trim((string) ($_POST['description'] ?? "")), 0, 255),
                "setup_fee" => $money($_POST['setup_fee'] ?? ""),
                "monthly_fee" => $money($_POST['monthly_fee'] ?? ""),
                "active" => !empty($_POST['active']) ? 1 : 0
            ]);
            $this->flash("success", "Módulo salvo. Os novos valores valem para as próximas faturas.", "/admin/modulos");
        }

        public function configuracoes(){
            $this->guard();
            $data['config'] = (new Setting())->getAll(0);
            $data['backup'] = $this->lastBackup();
            $data['title'] = "Configurações da assinatura - Administração";
            $this->view("settings", $data, "config");
        }

        public function salvarConfig(){
            $this->guard(true);
            // Link do instalador do app (o .exe passa de 10 MB, o limite de arquivo da hospedagem gratuita)
            $download = trim((string) ($_POST['antivirus_download_url'] ?? ""));
            if($download !== "" && (!filter_var($download, FILTER_VALIDATE_URL) || stripos($download, "https://") !== 0 || strlen($download) > 500)){
                $this->flash("error", "O link de download do app precisa ser um endereço https:// válido.", "/admin/configuracoes");
            }
            (new Setting())->save(0, [
                "saas_trial_days" => (string) max(0, min(90, (int) ($_POST['saas_trial_days'] ?? 14))),
                "saas_billing_day" => (string) max(1, min(28, (int) ($_POST['saas_billing_day'] ?? 10))),
                "saas_due_days" => (string) max(0, min(30, (int) ($_POST['saas_due_days'] ?? 3))),
                "saas_grace_days" => (string) max(0, min(60, (int) ($_POST['saas_grace_days'] ?? 5))),
                "saas_pix_key" => mb_substr(trim((string) ($_POST['saas_pix_key'] ?? "")), 0, 120),
                "saas_pay_instructions" => mb_substr(trim((string) ($_POST['saas_pay_instructions'] ?? "")), 0, 600),
                "saas_whatsapp" => preg_replace("/[^0-9+]/", "", (string) ($_POST['saas_whatsapp'] ?? "")),
                "saas_signup_open" => !empty($_POST['saas_signup_open']) ? "1" : "0",
                "saas_company_name" => mb_substr(trim((string) ($_POST['saas_company_name'] ?? "")), 0, 120),
                "saas_company_doc" => mb_substr(trim((string) ($_POST['saas_company_doc'] ?? "")), 0, 30),
                "saas_company_email" => mb_substr(trim((string) ($_POST['saas_company_email'] ?? "")), 0, 120),
                "saas_company_city" => mb_substr(trim((string) ($_POST['saas_company_city'] ?? "")), 0, 80),
                "antivirus_download_url" => $download
            ]);
            $this->flash("success", "Configurações salvas.", "/admin/configuracoes");
        }

        // Último backup automático (arquivo de status gravado pelo scripts/backup.php)
        private function lastBackup(){
            $file = Backup::statusFile();
            return is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        }

        private function flash($status, $text, $location){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: ".$location);
            exit();
        }
    }
?>
