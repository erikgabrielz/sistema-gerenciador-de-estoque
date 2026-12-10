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

            if(empty($data) || !password_verify($current, $data['password'])){
                $this->flash("error", "A senha atual está incorreta.", "/configuracoes");
            }

            // Mesmo padrão do login: senha com 8 caracteres
            if(strlen($password) !== 8){
                $this->flash("error", "A nova senha deve ter 8 caracteres.", "/configuracoes");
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
                    "text" => array_map(function($status){ return "msg_".$status; }, array_keys(ORDER_STATUS)),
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

        private function flash($status, $text, $location){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: ".$location);
            exit();
        }
    }
?>
