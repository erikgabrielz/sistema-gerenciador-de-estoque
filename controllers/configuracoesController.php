<?php
    class configuracoesController extends Controller{
        public function index(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $user = new User();
            $data['user'] = $user->getById($_SESSION['id']);

            $session = new Session();
            $data['sessions'] = $session->getByUser($_SESSION['id']);

            $data['title'] = "Configurações - ".APP_NAME;
            $this->loadView("config/config_account", $data);
        }

        public function updateUser(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(isset($_POST['email']) && !empty($_POST['email'])){
                $email = addslashes($_POST['email']);
            }

            if(isset($_POST['password']) && !empty($_POST['password'])){
                $password = addslashes($_POST['password']);

                if(isset($_POST['confirm-password']) && !empty($_POST['confirm-password'])){
                    $confirm_password = addslashes($_POST['confirm-password']);
                }

                if($password != $confirm_password){
                    $_SESSION['message']['text'] = "As senhas não conferem.";
                    header("Location: /configuracoes");
                    exit();
                }
    
                $password = password_hash(addslashes($_POST['password']), PASSWORD_DEFAULT);
            }
            

            $user = new User();
            
            if(!empty($email)){
                $return = $user->updateEmail($_SESSION['id'], $email);
            }

            if(!empty($password)){
                $return = $user->updatePassword($_SESSION['id'], $password);
            }

            if($return){
                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Operação realizada com sucesso!"
                ];
            }

            header("Location: /configuracoes");
        }
    
        // Dados da loja: aparecem na impressão, na página de acompanhamento e no WhatsApp
        public function loja(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $setting = new Setting();
            $data['store'] = $setting->getAll($_SESSION['id']);
            $data['title'] = "Dados da loja - ".APP_NAME;
            $this->loadView("config/config_store", $data);
        }

        public function salvarLoja(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(!isset($_POST['store_name']) || trim($_POST['store_name']) === ""){
                $_SESSION['message']['text'] = "Informe o nome da loja.";
                header("Location: /configuracoes/loja");
                exit();
            }

            $values = [];
            foreach(["store_name", "store_phone", "store_whatsapp", "store_email", "store_address", "store_document"] as $field){
                $values[$field] = isset($_POST[$field]) ? trim($_POST[$field]) : "";
            }

            // Logo: só imagem, até 2 MB, salva com nome fixo por loja
            if(isset($_FILES['store_logo']) && $_FILES['store_logo']['error'] === UPLOAD_ERR_OK){
                $types = ["image/png" => "png", "image/jpeg" => "jpg", "image/webp" => "webp"];
                $info = @getimagesize($_FILES['store_logo']['tmp_name']);

                if($_FILES['store_logo']['size'] > 2 * 1024 * 1024 || $info === false || !isset($types[$info['mime']])){
                    $_SESSION['message']['text'] = "A logo precisa ser uma imagem PNG, JPG ou WEBP de até 2 MB.";
                    header("Location: /configuracoes/loja");
                    exit();
                }

                $folder = "assets/uploads/logos";
                if(!is_dir($folder)){
                    mkdir($folder, 0755, true);
                }

                // Remove a logo anterior (pode ter outra extensão)
                foreach(glob($folder."/logo-".$_SESSION['id'].".*") as $old){
                    unlink($old);
                }

                $file = $folder."/logo-".$_SESSION['id'].".".$types[$info['mime']];
                if(move_uploaded_file($_FILES['store_logo']['tmp_name'], $file)){
                    $values['store_logo'] = $file;
                }
            }

            if(isset($_POST['remove_logo'])){
                foreach(glob("assets/uploads/logos/logo-".$_SESSION['id'].".*") as $old){
                    unlink($old);
                }
                $values['store_logo'] = "";
            }

            $setting = new Setting();
            if($setting->save($_SESSION['id'], $values)){
                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Dados da loja salvos!"
                ];
            }

            header("Location: /configuracoes/loja");
        }
    
        // ---------- Minha conta ----------

        public function salvarConta(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $name = isset($_POST['name']) ? trim($_POST['name']) : "";
            $email = isset($_POST['email']) ? trim($_POST['email']) : "";

            if($name === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)){
                $this->flash("error", "Informe seu nome e um e-mail válido.", "/configuracoes");
            }

            $user = new User();
            $user->updateName($_SESSION['id'], mb_substr($name, 0, 50));
            $user->updateEmail($_SESSION['id'], $email);

            $this->flash("success", "Dados da conta atualizados!", "/configuracoes");
        }

        public function alterarSenha(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $current = isset($_POST['current_password']) ? $_POST['current_password'] : "";
            $password = isset($_POST['password']) ? $_POST['password'] : "";
            $confirm = isset($_POST['confirm-password']) ? $_POST['confirm-password'] : "";

            $user = new User();
            $data = $user->getById($_SESSION['id']);

            if(empty($data) || !(password_verify($current, $data['password']) || password_verify(addslashes($current), $data['password']))){
                $this->flash("error", "A senha atual está incorreta.", "/configuracoes");
            }

            $problem = User::passwordProblem($password);
            if($problem !== null){
                $this->flash("error", $problem, "/configuracoes");
            }

            if($password !== $confirm){
                $this->flash("error", "As senhas não conferem.", "/configuracoes");
            }

            $user->updatePassword($_SESSION['id'], password_hash($password, PASSWORD_DEFAULT));

            // Por segurança, desconecta os outros aparelhos
            $session = new Session();
            $session->deleteOthers($_SESSION['id'], $_COOKIE['token']);

            $this->flash("success", "Senha alterada! Os outros aparelhos conectados foram desconectados.", "/configuracoes");
        }

        public function encerrarSessoes(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $session = new Session();
            $total = $session->deleteOthers($_SESSION['id'], $_COOKIE['token']);

            $this->flash("success", $total > 0 ? $total." sessão(ões) encerrada(s)." : "Não havia outras sessões abertas.", "/configuracoes");
        }

        // ---------- Seções simples (O.S, mensagens, impressão, estoque) ----------

        public function os(){ $this->section("os", "config/config_orders", "Ordens de serviço"); }
        public function mensagens(){ $this->section("mensagens", "config/config_messages", "Mensagens do WhatsApp"); }
        public function impressao(){ $this->section("impressao", "config/config_print", "Impressão"); }
        public function estoque(){ $this->section("estoque", "config/config_stock", "Estoque e cadastros"); }

        public function modulos(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            if(!isset($_SESSION['level']) || (int) $_SESSION['level'] !== 1){
                $this->flash("error", "Somente o administrador pode gerenciar os módulos.", "/configuracoes");
            }

            if(empty($_SESSION['module_access_csrf'])){
                $_SESSION['module_access_csrf'] = bin2hex(random_bytes(32));
            }

            $access = new ModuleAccess();
            $data = [
                "users" => $access->usersWithAndroidAccess(),
                "csrfToken" => $_SESSION['module_access_csrf'],
                "title" => "Módulos - ".APP_NAME
            ];
            $this->loadView("config/config_modules", $data);
        }

        public function salvarModuloAndroid(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            if(!isset($_SESSION['level']) || (int) $_SESSION['level'] !== 1){
                $this->flash("error", "Somente o administrador pode gerenciar os módulos.", "/configuracoes");
            }
            if($_SERVER['REQUEST_METHOD'] !== "POST"
                || !isset($_POST['csrf_token'])
                || !is_string($_POST['csrf_token'])
                || $_POST['csrf_token'] === ""
                || empty($_SESSION['module_access_csrf'])
                || !hash_equals($_SESSION['module_access_csrf'], $_POST['csrf_token'])){
                $this->flash("error", "A solicitação expirou. Atualize a página e tente novamente.", "/configuracoes/modulos");
            }

            $userId = isset($_POST['user_id']) ? filter_var($_POST['user_id'], FILTER_VALIDATE_INT) : false;
            if(!$userId || $userId < 1){
                $this->flash("error", "Conta inválida.", "/configuracoes/modulos");
            }

            $access = new ModuleAccess();
            if(!$access->userExists($userId)){
                $this->flash("error", "Conta não encontrada.", "/configuracoes/modulos");
            }

            $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : "";
            if($action === "release_device"){
                $released = $access->releaseDevice($userId);
                $this->flash(
                    "success",
                    $released ? "Vínculo removido. A conta já pode ser ativada em outro computador." : "Esta conta não tinha um computador vinculado.",
                    "/configuracoes/modulos"
                );
            }

            $expiresOn = isset($_POST['expires_on']) && is_string($_POST['expires_on'])
                ? trim($_POST['expires_on'])
                : "";
            $expiresAt = null;
            if($expiresOn !== ""){
                $date = DateTime::createFromFormat("!Y-m-d", $expiresOn);
                if(!$date || $date->format("Y-m-d") !== $expiresOn){
                    $this->flash("error", "Informe uma data de vencimento válida.", "/configuracoes/modulos");
                }
                $expiresAt = $date->format("Y-m-d")." 23:59:59";
            }

            $active = isset($_POST['active']) && $_POST['active'] === "1";
            $access->setAndroidAccess($userId, $active, $expiresAt, $_SESSION['id']);
            $this->flash(
                "success",
                $active ? "Acesso ao módulo salvo." : "Acesso ao módulo desativado.",
                "/configuracoes/modulos"
            );
        }

        private function section($name, $view, $title){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $setting = new Setting();
            $data['store'] = $setting->getAll($_SESSION['id']);
            $data['title'] = $title." - ".APP_NAME;
            $this->loadView($view, $data);
        }

        // Salva uma seção. Campos de texto, números e liga/desliga de cada seção:
        public function salvar($section = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $sections = [
                "os" => [
                    "text" => ["warranty_text"],
                    "number" => ["deadline_days" => [0, 90], "warranty_days" => [0, 730]],
                    "toggle" => ["budget_default"]
                ],
                "mensagens" => [
                    "text" => array_merge(array_map(function($status){ return "msg_".$status; }, array_keys(ORDER_STATUS)), ["msg_alteracao", "msg_via"]),
                    "number" => [],
                    "toggle" => []
                ],
                "impressao" => [
                    "text" => ["print_footer"],
                    "number" => [],
                    "toggle" => ["print_qr", "print_checklist", "print_signatures"]
                ],
                "estoque" => [
                    "text" => [],
                    "number" => ["low_stock_limit" => [0, 100]],
                    "toggle" => []
                ]
            ];

            if(!isset($sections[$section])){
                header("Location: /configuracoes");
                exit();
            }

            $values = [];

            // "Restaurar padrão": volta os campos de texto da seção para o texto original
            if(isset($_POST['restore'])){
                foreach($sections[$section]['text'] as $field){
                    $values[$field] = Setting::DEFAULTS[$field];
                }
            }else{
                foreach($sections[$section]['text'] as $field){
                    $values[$field] = isset($_POST[$field]) ? trim($_POST[$field]) : "";
                }

                foreach($sections[$section]['number'] as $field => $range){
                    $number = isset($_POST[$field]) ? (int) $_POST[$field] : (int) Setting::DEFAULTS[$field];
                    $values[$field] = (string) max($range[0], min($range[1], $number));
                }

                foreach($sections[$section]['toggle'] as $field){
                    $values[$field] = isset($_POST[$field]) ? "1" : "0";
                }

                if($section == "os"){
                    $values['checklist_items'] = $this->checklistFromForm();
                }
            }

            $setting = new Setting();
            $setting->save($_SESSION['id'], $values);

            $this->flash("success", isset($_POST['restore']) ? "Textos restaurados para o padrão." : "Configurações salvas!", "/configuracoes/".$section);
        }

        // Itens do checklist vindos do formulário (texto + chave); itens novos ganham uma chave nova
        private function checklistFromForm(){
            $labels = isset($_POST['checklist_label']) && is_array($_POST['checklist_label']) ? $_POST['checklist_label'] : [];
            $keys = isset($_POST['checklist_key']) && is_array($_POST['checklist_key']) ? $_POST['checklist_key'] : [];
            $items = [];
            $used = [];

            foreach($labels as $i => $label){
                $label = trim(mb_substr($label, 0, 40));
                if($label === ""){
                    continue;
                }

                $key = isset($keys[$i]) ? preg_replace("/[^a-z0-9_]/", "", $keys[$i]) : "";

                if($key === "" || isset($used[$key])){
                    // Gera chave a partir do texto: "Leitor de chip" => item_leitor_de_chip
                    $slug = strtolower(preg_replace("/[^A-Za-z0-9]+/", "_", iconv("UTF-8", "ASCII//TRANSLIT//IGNORE", $label)));
                    $key = "item_".trim(substr($slug, 0, 30), "_");
                    while(isset($used[$key])){
                        $key .= "_2";
                    }
                }

                $used[$key] = true;
                $items[] = ["key" => $key, "label" => $label];
            }

            // Lista vazia = volta para o checklist padrão do sistema
            return empty($items) ? "" : json_encode($items, JSON_UNESCAPED_UNICODE);
        }

        // ---------- Backup (somente administrador) ----------

        public function backup(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $backup = new Backup();
            $data['summary'] = $_SESSION['level'] == 1 ? $backup->summary() : [];
            $data['title'] = "Backup - ".APP_NAME;
            $this->loadView("config/config_backup", $data);
        }

        public function baixarBackup(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            if($_SESSION['level'] != 1){
                $this->flash("error", "Somente o administrador pode baixar o backup.", "/configuracoes/backup");
            }

            $backup = new Backup();
            $sql = $backup->dump();

            header("Content-Type: application/sql; charset=utf-8");
            header("Content-Disposition: attachment; filename=\"backup-".date("Y-m-d-His").".sql\"");
            header("Content-Length: ".strlen($sql));
            echo $sql;
            exit();
        }

        // Exporta todos os dados da loja logada (JSON): cópia de segurança da loja e pedido de dados (LGPD)
        public function exportarDados(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $backup = new Backup();
            $json = json_encode($backup->exportStore($_SESSION['id']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            header("Content-Type: application/json; charset=utf-8");
            header("Content-Disposition: attachment; filename=\"dados-da-loja-".date("Y-m-d-His").".json\"");
            header("Content-Length: ".strlen($json));
            echo $json;
            exit();
        }

        // ---------- WhatsApp ----------

        public function whatsapp(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $setting = new Setting();
            $whatsapp = new WhatsApp();

            $data['store'] = $setting->getAll($_SESSION['id']);
            $data['log'] = $whatsapp->latest($_SESSION['id']);
            $data['isAdmin'] = isset($_SESSION['level']) && $_SESSION['level'] == 1;
            $data['server'] = ["url" => Setting::get("wa_server_url", 0), "hasToken" => Setting::get("wa_server_token", 0) !== ""];
            $data['title'] = "WhatsApp - ".APP_NAME;
            $this->loadView("config/config_whatsapp", $data);
        }

        // Situação da conexão para a tela (QR code, conectado...)
        public function whatsappStatus(){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin()){
                echo json_encode(["ok" => false, "offline" => true]);
                exit();
            }

            $status = WhatsApp::status($_SESSION['id']);

            // Primeira vez que o WhatsApp da loja conecta: já liga o envio automático
            // (quem nunca mexeu na opção quer que as mensagens saiam; dá para desligar depois)
            if(isset($status['status']) && $status['status'] == "conectado"){
                $setting = new Setting();

                if(!$setting->isSaved($_SESSION['id'], "wa_enabled")){
                    $setting->save($_SESSION['id'], ["wa_enabled" => "1"]);
                    $status['auto_enabled'] = true;
                }
            }

            echo json_encode($status);
        }

        public function salvarWhatsapp(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $values = ["wa_enabled" => isset($_POST['wa_enabled']) ? "1" : "0"];

            foreach(array_merge(array_keys(ORDER_STATUS), ["alteracao", "via"]) as $status){
                $values[WhatsApp::autoKey($status)] = isset($_POST[WhatsApp::autoKey($status)]) ? "1" : "0";
            }

            $setting = new Setting();
            $setting->save($_SESSION['id'], $values);

            $this->flash("success", $values['wa_enabled'] === "1" ? "Envio automático ligado!" : "Configurações salvas. O envio automático está desligado.", "/configuracoes/whatsapp");
        }

        // Endereço e token do serviço (vale para todas as lojas, só o administrador altera)
        public function servidorWhatsapp(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            if(!isset($_SESSION['level']) || $_SESSION['level'] != 1){
                $this->flash("error", "Só o administrador pode alterar o servidor do WhatsApp.", "/configuracoes/whatsapp");
            }

            $url = isset($_POST['wa_server_url']) ? rtrim(trim($_POST['wa_server_url']), "/") : "";

            if($url !== "" && !preg_match('#^https?://[a-zA-Z0-9.-]+(:\d{2,5})?$#', $url)){
                $this->flash("error", "Endereço inválido. Ex.: https://seu-nome.ngrok-free.dev", "/configuracoes/whatsapp");
            }

            $values = ["wa_server_url" => $url];

            // Token vazio = mantém o atual
            if(isset($_POST['wa_server_token']) && trim($_POST['wa_server_token']) !== ""){
                $values['wa_server_token'] = trim($_POST['wa_server_token']);
            }

            $setting = new Setting();
            $setting->save(0, $values);

            $ping = WhatsApp::ping();

            if(!empty($ping['ok'])){
                $this->flash("success", "Servidor do WhatsApp salvo e respondendo!", "/configuracoes/whatsapp");
            }

            $this->flash("error", "Servidor salvo, mas o teste falhou: ".htmlspecialchars(isset($ping['error']) ? $ping['error'] : "sem resposta"), "/configuracoes/whatsapp");
        }

        public function testarWhatsapp(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $phone = isset($_POST['phone']) ? preg_replace('/\D/', '', $_POST['phone']) : "";

            if(strlen($phone) < 10 || strlen($phone) > 13){
                $this->flash("error", "Informe um telefone com DDD.", "/configuracoes/whatsapp");
            }

            $whatsapp = new WhatsApp();
            $result = $whatsapp->send($_SESSION['id'], $phone, "Teste do ".Setting::get("store_name").": as mensagens automáticas do sistema estão funcionando! ✅");

            if($result['ok']){
                $this->flash("success", "Mensagem de teste enviada!", "/configuracoes/whatsapp");
            }

            $this->flash("error", "Não foi possível enviar: ".htmlspecialchars($result['error']), "/configuracoes/whatsapp");
        }

        public function desconectarWhatsapp(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $result = WhatsApp::logout($_SESSION['id']);

            if(!empty($result['ok'])){
                $this->flash("success", "WhatsApp desconectado. Um novo QR code vai aparecer para conectar de novo.", "/configuracoes/whatsapp");
            }

            $this->flash("error", "Não foi possível desconectar: ".htmlspecialchars(isset($result['error']) ? $result['error'] : "erro desconhecido"), "/configuracoes/whatsapp");
        }

        // ---------- E-mail (SMTP) ----------

        public function email(){ $this->section("email", "config/config_email", "E-mail"); }

        public function salvarEmail(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $setting = new Setting();
            $current = $setting->getAll($_SESSION['id']);

            $host = isset($_POST['smtp_host']) ? trim($_POST['smtp_host']) : "";
            $user = isset($_POST['smtp_user']) ? trim($_POST['smtp_user']) : "";
            $from = isset($_POST['smtp_from']) ? trim($_POST['smtp_from']) : "";
            $secure = isset($_POST['smtp_secure']) && in_array($_POST['smtp_secure'], ["tls", "ssl", "none"]) ? $_POST['smtp_secure'] : "tls";
            $port = isset($_POST['smtp_port']) ? (int) $_POST['smtp_port'] : 587;

            // Senha vazia = mantém a que já estava salva
            $pass = isset($_POST['smtp_pass']) && $_POST['smtp_pass'] !== "" ? $_POST['smtp_pass'] : $current['smtp_pass'];

            if($host !== "" && !preg_match('/^[a-zA-Z0-9.-]+$/', $host)){
                $this->flash("error", "Servidor SMTP inválido. Ex.: smtp.gmail.com", "/configuracoes/email");
            }

            if($from !== "" && !filter_var($from, FILTER_VALIDATE_EMAIL)){
                $this->flash("error", "E-mail do remetente inválido.", "/configuracoes/email");
            }

            if($host !== "" && ($user === "" || $pass === "")){
                $this->flash("error", "Informe o usuário e a senha do e-mail.", "/configuracoes/email");
            }

            $setting->save($_SESSION['id'], [
                "smtp_host" => $host,
                "smtp_port" => (string) max(1, min(65535, $port)),
                "smtp_secure" => $secure,
                "smtp_user" => mb_substr($user, 0, 100),
                "smtp_pass" => $pass,
                "smtp_from" => $from,
                "smtp_from_name" => isset($_POST['smtp_from_name']) ? mb_substr(trim($_POST['smtp_from_name']), 0, 60) : ""
            ]);

            if(isset($_POST['test'])){
                $this->testarEmail();
            }

            $this->flash("success", "Configuração de e-mail salva!", "/configuracoes/email");
        }

        // Envia um e-mail de teste para o e-mail da conta
        public function testarEmail(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $setting = new Setting();
            $smtp = $setting->smtpConfig($_SESSION['id']);

            if($smtp === false){
                $this->flash("error", "Preencha e salve os dados do SMTP antes de testar.", "/configuracoes/email");
            }

            $mailer = new Mailer($smtp);
            $html = "<p>Tudo certo! O envio de e-mail do <strong>".htmlspecialchars(APP_NAME)."</strong> está funcionando.</p><p>O \"Esqueceu a senha?\" da tela de login já pode ser usado.</p>";

            if($mailer->send($_SESSION['email'], "Teste de e-mail - ".APP_NAME, $html)){
                $this->flash("success", "E-mail de teste enviado para ".htmlspecialchars($_SESSION['email'])."! Confira a caixa de entrada (e o spam).", "/configuracoes/email");
            }

            $this->flash("error", "Não foi possível enviar: ".htmlspecialchars($mailer->error), "/configuracoes/email");
        }

        public function removerEmail(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $setting = new Setting();
            $values = [];
            foreach(["smtp_host", "smtp_port", "smtp_secure", "smtp_user", "smtp_pass", "smtp_from", "smtp_from_name"] as $field){
                $values[$field] = Setting::DEFAULTS[$field];
            }
            $setting->save($_SESSION['id'], $values);

            $this->flash("success", "Configuração de e-mail removida.", "/configuracoes/email");
        }

        private function flash($status, $text, $location){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: ".$location);
            exit();
        }
    }
?>
