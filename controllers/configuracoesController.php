<?php
    class configuracoesController extends Controller{
        public function index(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $user = new User();
            $data['user'] = $user->getById(Access::userId());

            $session = new Session();
            $data['sessions'] = $session->getByUser(Access::userId());
            $data['mySignature'] = $user->signatureOf(Access::userId());
            if(empty($_SESSION['signature_csrf'])){
                $_SESSION['signature_csrf'] = bin2hex(random_bytes(16));
            }
            $data['signatureCsrf'] = $_SESSION['signature_csrf'];

            $data['title'] = "Configurações - ".APP_NAME;
            $this->loadView("config/config_account", $data);
        }

        // Assinatura do técnico: desenhada uma vez, usada para assinar as O.S depois do cliente
        public function salvarAssinatura(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            $back = "/configuracoes#minha-assinatura";
            if($_SERVER['REQUEST_METHOD'] !== "POST" || empty($_POST['csrf_token']) || empty($_SESSION['signature_csrf']) || !hash_equals($_SESSION['signature_csrf'], (string) $_POST['csrf_token'])){
                $this->flash("error", "O formulário expirou. Tente de novo.", $back);
            }

            $user = new User();
            if(!empty($_POST['remove'])){
                $user->saveSignature(Access::userId(), null);
                Audit::log("assinatura_tecnico", null, "Removeu a assinatura cadastrada");
                $this->flash("success", "Assinatura removida.", $back);
            }

            $image = (string) ($_POST['signature'] ?? "");
            $binary = preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $image) && strlen($image) <= 400000 ? base64_decode(substr($image, 22), true) : false;
            $info = $binary ? @getimagesizefromstring($binary) : false;
            if(!$info || $info[2] !== IMAGETYPE_PNG){
                $this->flash("error", "Desenhe a sua assinatura no quadro.", $back);
            }
            if(empty($_POST['agree'])){
                $this->flash("error", "Marque que autoriza o uso da assinatura nas O.S.", $back);
            }

            $user->saveSignature(Access::userId(), $image);
            Audit::log("assinatura_tecnico", null, "Cadastrou a assinatura para as O.S");
            $this->flash("success", "Assinatura salva. Ela será usada quando você assinar as O.S como técnico.", $back);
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
                $return = $user->updateEmail(Access::userId(), $email);
            }

            if(!empty($password)){
                $return = $user->updatePassword(Access::userId(), $password);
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

            Access::require("config_loja", "/configuracoes");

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

            Access::require("config_loja", "/configuracoes");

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
            Audit::log("config_salva", null, "Dados da loja");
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
            $user->updateName(Access::userId(), mb_substr($name, 0, 50));
            $user->updateEmail(Access::userId(), $email);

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
            $data = $user->getById(Access::userId());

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

            $user->updatePassword(Access::userId(), password_hash($password, PASSWORD_DEFAULT));

            // Por segurança, desconecta os outros aparelhos
            $session = new Session();
            $session->deleteOthers(Access::userId(), $_COOKIE['token']);

            $this->flash("success", "Senha alterada! Os outros aparelhos conectados foram desconectados.", "/configuracoes");
        }

        public function encerrarSessoes(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $session = new Session();
            $total = $session->deleteOthers(Access::userId(), $_COOKIE['token']);

            $this->flash("success", $total > 0 ? $total." sessão(ões) encerrada(s)." : "Não havia outras sessões abertas.", "/configuracoes");
        }

        // ---------- Seções simples (O.S, mensagens, impressão, estoque) ----------

        public function os(){ $this->section("os", "config/config_orders", "Ordens de serviço"); }
        public function mensagens(){ $this->section("mensagens", "config/config_messages", "Mensagens do WhatsApp"); }
        public function impressao(){ $this->section("impressao", "config/config_print", "Impressão"); }
        public function estoque(){ $this->section("estoque", "config/config_stock", "Estoque e cadastros"); }
        public function pagamentos(){ $this->section("pagamentos", "config/config_payments", "Pagamentos e taxas"); }

        public function modulos(){
            // Substituída pela gestão de módulos por empresa no painel do administrador
            $_SESSION['message'] = ["status" => "success", "text" => "Os módulos (inclusive o app de remoção de vírus) agora são ativados por empresa em Administração > Lojas."];
            header("Location: /admin");
            exit();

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

        // ---------- App de remoção de vírus (página da loja, só com o módulo ativo) ----------

        public function antivirus(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            Access::require("config_loja", "/configuracoes");
            Module::require("antivirus");

            $sub = new Subscription();
            $modules = $sub->storeModules($_SESSION['id']);
            $data['module'] = isset($modules['antivirus']) ? $modules['antivirus'] : null;
            $data['isAdmin'] = Subscription::isAdminStore($_SESSION['id']);

            // Computador vinculado e validade do acesso do app (dados da conta da loja)
            $data['device'] = null;
            if(class_exists("ModuleAccess")){
                foreach((new ModuleAccess())->usersWithAndroidAccess() as $row){
                    if((int) $row['id'] === (int) $_SESSION['id']){ $data['device'] = $row; break; }
                }
            }
            // O app entra com a conta do dono da loja
            $data['login'] = $data['device'] ? (string) $data['device']['user'] : "";
            $data['swapRequested'] = Setting::get("antivirus_swap_requested");
            $installer = self::antivirusFile();
            $link = Setting::get("antivirus_download_url", 0);
            $data['installer'] = is_file($installer)
                ? ["size" => filesize($installer), "date" => filemtime($installer)]
                : ($link !== "" ? ["link" => true] : null);
            if(empty($_SESSION['antivirus_csrf'])){
                $_SESSION['antivirus_csrf'] = bin2hex(random_bytes(16));
            }
            $data['csrfToken'] = $_SESSION['antivirus_csrf'];
            $data['title'] = "Remoção de vírus - ".APP_NAME;
            $this->loadView("config/config_antivirus", $data);
        }

        // Instalador do app (Windows). Fica fora do acesso direto pela web: só baixa quem tem o módulo ativo.
        public static function antivirusFile(){
            return dirname(__DIR__).DIRECTORY_SEPARATOR."android-cleaner".DIRECTORY_SEPARATOR."dist".DIRECTORY_SEPARATOR."AssistenteLimpezaAndroid.exe";
        }

        public function baixarAntivirus(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            Access::require("config_loja", "/configuracoes");
            Module::require("antivirus");

            $file = self::antivirusFile();
            if(!is_file($file)){
                // Instalador guardado fora (Google Drive etc.): o link só é entregue a quem tem o módulo
                $link = Setting::get("antivirus_download_url", 0);
                if($link === "" || stripos($link, "https://") !== 0){
                    $this->flash("error", "O instalador do app ainda não está disponível. Fale com o suporte.", "/configuracoes/antivirus");
                }
                Audit::log("config_salva", null, "Baixou o instalador do app de remoção de vírus");
                header("Location: ".$link);
                exit();
            }

            Audit::log("config_salva", null, "Baixou o instalador do app de remoção de vírus");

            @set_time_limit(0);
            while(ob_get_level() > 0){
                ob_end_clean();
            }
            header("Content-Type: application/octet-stream");
            header("Content-Disposition: attachment; filename=\"AssistenteLimpezaAndroid.exe\"");
            header("Content-Length: ".filesize($file));
            header("X-Content-Type-Options: nosniff");
            header("Cache-Control: private, no-store");
            readfile($file);
            exit();
        }

        // A loja pede a troca do computador; quem libera é o administrador
        public function pedirTrocaComputador(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            Access::require("config_loja", "/configuracoes");
            Module::require("antivirus");

            if($_SERVER['REQUEST_METHOD'] !== "POST" || empty($_POST['csrf_token']) || empty($_SESSION['antivirus_csrf']) || !hash_equals($_SESSION['antivirus_csrf'], (string) $_POST['csrf_token'])){
                $this->flash("error", "O formulário expirou. Tente de novo.", "/configuracoes/antivirus");
            }

            $last = Setting::get("antivirus_swap_requested");
            if($last && strtotime($last) > strtotime("-1 hour")){
                $this->flash("error", "Pedido já enviado às ".date("H:i", strtotime($last)).". Aguarde a liberação.", "/configuracoes/antivirus");
            }

            $reason = mb_substr(trim(preg_replace("/\s+/", " ", (string) ($_POST['reason'] ?? ""))), 0, 150);
            (new Setting())->save($_SESSION['id'], ["antivirus_swap_requested" => date("Y-m-d H:i:s")]);
            AdminNotice::send($_SESSION['id'], "antivirus", "troca_pc", "Pediu para TROCAR O COMPUTADOR do app de remoção de vírus".($reason !== "" ? " · motivo: ".$reason : "")." · libere em Administração > Lojas");
            $this->flash("success", "Pedido enviado. Assim que o computador for liberado, é só entrar no app no computador novo.", "/configuracoes/antivirus");
        }

        // A loja desiste da troca do computador
        public function cancelarTrocaComputador(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            Access::require("config_loja", "/configuracoes");
            Module::require("antivirus");

            if($_SERVER['REQUEST_METHOD'] !== "POST" || empty($_POST['csrf_token']) || empty($_SESSION['antivirus_csrf']) || !hash_equals($_SESSION['antivirus_csrf'], (string) $_POST['csrf_token'])){
                $this->flash("error", "O formulário expirou. Tente de novo.", "/configuracoes/antivirus");
            }
            if(!Setting::get("antivirus_swap_requested")){
                $this->flash("error", "Não há pedido de troca em aberto.", "/configuracoes/antivirus");
            }

            (new Setting())->save($_SESSION['id'], ["antivirus_swap_requested" => ""]);
            AdminNotice::send($_SESSION['id'], "antivirus", "troca_pc", "Cancelou o pedido de troca do computador do app de remoção de vírus");
            $this->flash("success", "Pedido de troca cancelado. O app continua no computador atual.", "/configuracoes/antivirus");
        }

        public function salvarModuloAndroid(){
            header("Location: /admin");
            exit();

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

        // ---------- Equipe (só o dono) ----------

        public function equipe(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("equipe", "/configuracoes");

            $user = new User();
            $data['members'] = $user->members($_SESSION['id']);
            $data['csrfToken'] = $this->teamToken();
            $branchModel = new Branch();
            $data['branches'] = $branchModel->forStore($_SESSION['id'], true);
            $data['memberBranches'] = [];
            foreach($data['members'] as $m){
                $data['memberBranches'][(int) $m['id']] = $branchModel->userBranches($m['id']);
            }
            $data['access'] = isset($_SESSION['team_access']) ? $_SESSION['team_access'] : null;
            unset($_SESSION['team_access']);
            $data['title'] = "Equipe - ".APP_NAME;
            $this->loadView("config/config_team", $data);
        }

        public function equipeAdicionar(){
            $this->teamGuard();

            $name = trim(preg_replace("/\s+/", " ", isset($_POST['name']) ? $_POST['name'] : ""));
            $login = strtolower(trim(isset($_POST['user']) ? $_POST['user'] : ""));
            $email = strtolower(trim(isset($_POST['email']) ? $_POST['email'] : ""));
            $role = isset($_POST['role']) ? $_POST['role'] : "";
            $password = isset($_POST['password']) ? (string) $_POST['password'] : "";

            if(mb_strlen($name) < 2 || mb_strlen($name) > 50){
                $this->flash("error", "Informe o nome do funcionário (2 a 50 letras).", "/configuracoes/equipe");
            }

            if(!preg_match("/^[a-z0-9._-]{3,30}$/", $login)){
                $this->flash("error", "Usuário de acesso inválido: use de 3 a 30 letras, números, ponto, hífen ou _ (sem espaços).", "/configuracoes/equipe");
            }

            if(!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100){
                $this->flash("error", "Informe um e-mail válido. Ele serve para o funcionário recuperar a senha.", "/configuracoes/equipe");
            }

            if(!in_array($role, ["gerente", "tecnico"])){
                $this->flash("error", "Escolha o perfil: gerente ou técnico.", "/configuracoes/equipe");
            }

            $userModel = new User();
            $taken = $userModel->loginTaken($login, $email);
            if($taken){
                $this->flash("error", $taken['user'] === $login ? "Esse usuário de acesso já existe. Escolha outro." : "Esse e-mail já está em uso por outra conta.", "/configuracoes/equipe");
            }

            // Senha em branco: o sistema gera uma provisória
            $generated = $password === "";
            if($generated){
                $password = $this->temporaryPassword();
            }

            $problem = User::passwordProblem($password);
            if($problem){
                $this->flash("error", $problem, "/configuracoes/equipe");
            }

            $id = $userModel->addMember($_SESSION['id'], $name, $login, $email, $role, $password);
            if(!$id){
                $this->flash("error", "Não foi possível cadastrar. Tente novamente.", "/configuracoes/equipe");
            }

            Audit::log("equipe", $id, "Adicionou ".$name." (".Access::ROLES[$role].")");

            // Mostrado uma vez só, num quadro que não some sozinho
            $_SESSION['team_access'] = ["name" => $name, "user" => $login, "password" => $generated ? $password : "", "new" => true];
            $this->flash("success", htmlspecialchars($name)." foi adicionado(a) como ".Access::ROLES[$role].".", "/configuracoes/equipe");
        }

        // Muda o perfil ou ativa/desativa um funcionário
        public function equipeSalvar($id = ""){
            $this->teamGuard();

            $userModel = new User();
            $member = $userModel->member($_SESSION['id'], (int) $id);
            if(!$member){
                $this->flash("error", "Funcionário não encontrado.", "/configuracoes/equipe");
            }

            $changes = [];
            $values = [];

            if(isset($_POST['role']) && in_array($_POST['role'], ["gerente", "tecnico"]) && $_POST['role'] !== $member['role']){
                $values['role'] = $_POST['role'];
                $changes[] = "perfil ".Access::ROLES[$member['role']]." → ".Access::ROLES[$_POST['role']];
            }

            if(isset($_POST['status']) && in_array($_POST['status'], ["0", "1"], true) && (int) $_POST['status'] !== (int) $member['status']){
                $values['status'] = (int) $_POST['status'];
                $changes[] = $values['status'] ? "reativado" : "desativado";
            }

            if(empty($values)){
                $this->flash("success", "Nada mudou.", "/configuracoes/equipe");
            }

            $userModel->updateMember($_SESSION['id'], $member['id'], $values);

            // Desativado ou com perfil novo: derruba as sessões abertas (entra de novo com as permissões novas)
            (new Session())->deleteByUser($member['id']);

            Audit::log("equipe", $member['id'], $member['name'].": ".implode(", ", $changes));
            $this->flash("success", $member['name'].": ".implode(", ", $changes).".", "/configuracoes/equipe");
        }

        // Em quais filiais o funcionário trabalha (nenhuma marcada = todas)
        public function equipeFiliais($id = ""){
            $this->teamGuard();
            $member = (new User())->member($_SESSION['id'], (int) $id);
            if(!$member){
                $this->flash("error", "Funcionário não encontrado.", "/configuracoes/equipe");
            }
            $valid = array_map(function($b){ return (int) $b['id']; }, (new Branch())->forStore($_SESSION['id'], true));
            $chosen = array_values(array_intersect($valid, array_map("intval", (array) ($_POST['branches'] ?? []))));
            if(!empty($_POST['all']) || count($chosen) === count($valid)){
                $chosen = [];
            }
            (new Branch())->setUserBranches($member['id'], $chosen);
            (new Session())->deleteByUser($member['id']);
            $names = array_map(function($b){ return Branch::name($b); }, $chosen);
            Audit::log("equipe", $member['id'], $member['name'].": filiais = ".(empty($chosen) ? "todas" : implode(", ", $names)));
            $this->flash("success", $member['name'].": ".(empty($chosen) ? "acesso a todas as filiais." : "acesso a ".implode(", ", $names).".")." Ele(a) precisa entrar de novo.", "/configuracoes/equipe");
        }

        // Gera uma senha provisória nova para o funcionário (esqueceu e não tem e-mail, por exemplo)
        public function equipeSenha($id = ""){
            $this->teamGuard();

            $userModel = new User();
            $member = $userModel->member($_SESSION['id'], (int) $id);
            if(!$member){
                $this->flash("error", "Funcionário não encontrado.", "/configuracoes/equipe");
            }

            $password = $this->temporaryPassword();
            $userModel->updatePassword($member['id'], password_hash($password, PASSWORD_DEFAULT));
            (new Session())->deleteByUser($member['id']);

            Audit::log("equipe", $member['id'], $member['name'].": senha redefinida pelo dono");
            $_SESSION['team_access'] = ["name" => $member['name'], "user" => $member['user'], "password" => $password, "new" => false];
            $this->flash("success", "Senha de ".htmlspecialchars($member['name'])." redefinida. As sessões abertas dele(a) foram encerradas.", "/configuracoes/equipe");
        }

        // ---------- Plano e módulos (assinatura da loja) ----------

        public function plano(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            Access::require("plano", "/configuracoes");

            $sub = new Subscription();
            $data['modules'] = $sub->storeModules($_SESSION['id']);
            foreach($data['modules'] as $key => &$module){
                $module['quote_total'] = array_sum(array_column($sub->quote($_SESSION['id'], $key), "amount"));
            }
            unset($module);
            $data['invoices'] = $sub->invoices($_SESSION['id']);
            $data['overdue'] = $sub->overdue($_SESSION['id']);
            $data['isAdmin'] = Subscription::isAdminStore($_SESSION['id']);
            $data['pay'] = ["pix" => Setting::get("saas_pix_key", 0), "instructions" => Setting::get("saas_pay_instructions", 0), "whatsapp" => Setting::get("saas_whatsapp", 0)];
            $data['csrfToken'] = $this->teamToken();
            $data['title'] = "Plano e módulos - ".APP_NAME;
            $this->loadView("config/config_plan", $data);
        }

        // A loja pede o módulo; o administrador libera depois de receber o pagamento
        public function solicitarModulo($key = ""){
            $this->planGuard();
            $sub = new Subscription();
            $module = $sub->module($key);
            if(!$module || !(int) $module['active']){
                $this->flash("error", "Módulo não disponível.", "/configuracoes/plano");
            }

            $result = $sub->request($_SESSION['id'], $key);
            if(!$result){
                $this->flash("error", "Este módulo já está ativo ou já foi solicitado.", "/configuracoes/plano");
            }

            $this->flash("success", "Pedido do módulo ".htmlspecialchars($module['name'])." enviado".($result['total'] > 0 ? ". Valor: R$ ".number_format($result['total'], 2, ",", ".").". Faça o pagamento e envie o comprovante: o módulo é liberado assim que o pagamento for confirmado." : ". Ele será liberado em breve."), "/configuracoes/plano");
        }

        public function cancelarSolicitacao($key = ""){
            $this->planGuard();
            $sub = new Subscription();
            if(!$sub->cancelRequest($_SESSION['id'], $key)){
                $this->flash("error", "Não há pedido em aberto para este módulo.", "/configuracoes/plano");
            }
            $this->flash("success", "Pedido cancelado.", "/configuracoes/plano");
        }

        public function cancelarModulo($key = ""){
            $this->planGuard();
            $sub = new Subscription();
            $modules = $sub->storeModules($_SESSION['id']);
            if(!isset($modules[$key]) || $modules[$key]['status'] !== "active"){
                $this->flash("error", "Este módulo não está ativo.", "/configuracoes/plano");
            }
            $sub->setStatus($_SESSION['id'], $key, "canceled");
            Audit::log("config_salva", null, "Cancelou o módulo ".$modules[$key]['name']);
            $this->flash("success", "Módulo ".htmlspecialchars($modules[$key]['name'])." cancelado. Ele para de ser cobrado nas próximas faturas e os dados continuam guardados.", "/configuracoes/plano");
        }

        private function planGuard(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            Access::require("plano", "/configuracoes");
            if($_SERVER['REQUEST_METHOD'] !== "POST" || !isset($_POST['csrf_token']) || !is_string($_POST['csrf_token'])
                || empty($_SESSION['team_csrf']) || !hash_equals($_SESSION['team_csrf'], $_POST['csrf_token'])){
                $this->flash("error", "O formulário expirou. Tente de novo.", "/configuracoes/plano");
            }
        }

        // ---------- Registro de atividades ----------

        public function atividades(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("atividades", "/configuracoes");

            $filters = [
                "user" => isset($_GET['pessoa']) ? (int) $_GET['pessoa'] : 0,
                "action" => isset($_GET['acao']) ? (string) $_GET['acao'] : "",
                "start" => isset($_GET['inicio']) && preg_match("/^\d{4}-\d{2}-\d{2}$/", $_GET['inicio']) ? $_GET['inicio'] : date("Y-m-d", strtotime("-30 days")),
                "end" => isset($_GET['fim']) && preg_match("/^\d{4}-\d{2}-\d{2}$/", $_GET['fim']) ? $_GET['fim'] : date("Y-m-d")
            ];

            $audit = new Audit();
            $data['filters'] = $filters;
            $data['activities'] = $audit->list($_SESSION['id'], $filters);
            $data['members'] = (new User())->members($_SESSION['id']);
            $data['title'] = "Atividades - ".APP_NAME;
            $this->loadView("config/config_activity", $data);
        }

        private function teamToken(){
            if(empty($_SESSION['team_csrf'])){
                $_SESSION['team_csrf'] = bin2hex(random_bytes(32));
            }

            return $_SESSION['team_csrf'];
        }

        // Login + dono + POST com token válido
        private function teamGuard(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("equipe", "/configuracoes");

            if($_SERVER['REQUEST_METHOD'] !== "POST" || !isset($_POST['csrf_token']) || !is_string($_POST['csrf_token'])
                || empty($_SESSION['team_csrf']) || !hash_equals($_SESSION['team_csrf'], $_POST['csrf_token'])){
                $this->flash("error", "Sessão do formulário expirou. Tente de novo.", "/configuracoes/equipe");
            }
        }

        // 10 caracteres sem letras/números parecidos, sempre com letra e número
        private function temporaryPassword(){
            $letters = "abcdefghjkmnpqrstuvwxyz";
            $digits = "23456789";
            $all = $letters.$digits;

            $password = $letters[random_int(0, strlen($letters) - 1)].$digits[random_int(0, strlen($digits) - 1)];
            for($i = 0; $i < 8; $i++){
                $password .= $all[random_int(0, strlen($all) - 1)];
            }

            return str_shuffle($password);
        }

        private function section($name, $view, $title){
            if($this->validLogin()){
                Access::require($name == "email" ? "config_integracoes" : "config_loja", "/configuracoes");
            }

            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            // Configurações de módulo só existem com o módulo ativo
            $sectionModules = ["mensagens" => "whatsapp", "pagamentos" => "financeiro"];
            if(isset($sectionModules[$name])){
                Module::require($sectionModules[$name]);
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

            Access::require("config_loja", "/configuracoes");

            $sectionModules = ["mensagens" => "whatsapp", "pagamentos" => "financeiro"];
            if(isset($sectionModules[$section])){
                Module::require($sectionModules[$section]);
            }

            $sections = [
                "os" => [
                    "text" => ["warranty_text"],
                    "number" => ["deadline_days" => [0, 90], "warranty_days" => [0, 730]],
                    "toggle" => ["budget_default"]
                ],
                "mensagens" => [
                    "text" => array_merge(array_map(function($status){ return "msg_".$status; }, array_keys(ORDER_STATUS)), ["msg_alteracao", "msg_via", "msg_parceria_reserva", "msg_parceria_cancelada", "msg_parceria_baixa"]),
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
                ],
                "pagamentos" => [
                    "text" => ["pos_receipt_footer"],
                    "number" => [],
                    "decimal" => ["fee_pix" => [0, 20], "fee_debito" => [0, 20], "fee_credito" => [0, 30], "fee_credito_parcelado" => [0, 40]],
                    "toggle" => ["require_cash_open"]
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

                // Percentuais com vírgula: "3,49" => "3.49"
                foreach(isset($sections[$section]['decimal']) ? $sections[$section]['decimal'] : [] as $field => $range){
                    $number = isset($_POST[$field]) ? (float) str_replace(",", ".", preg_replace("/[^0-9,.]/", "", $_POST[$field])) : 0;
                    $values[$field] = number_format(max($range[0], min($range[1], $number)), 2, ".", "");
                }

                if($section == "os"){
                    $values['checklist_items'] = $this->checklistFromForm();
                }
            }

            $setting = new Setting();
            $setting->save($_SESSION['id'], $values);
            Audit::log("config_salva", null, ["os" => "Ordens de serviço", "mensagens" => "Mensagens do WhatsApp", "impressao" => "Impressão", "estoque" => "Estoque", "pagamentos" => "Pagamentos e taxas"][$section] ?? $section);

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

            Access::require("backup", "/configuracoes");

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

            Audit::log("backup_completo");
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

            Access::require("backup", "/configuracoes");

            Audit::log("dados_exportados");
            $backup = new Backup();
            $json = json_encode($backup->exportStore($_SESSION['id']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            header("Content-Type: application/json; charset=utf-8");
            header("Content-Disposition: attachment; filename=\"dados-da-loja-".date("Y-m-d-His").".json\"");
            header("Content-Length: ".strlen($json));
            echo $json;
            exit();
        }

        // ---------- Restaurar o arquivo .json da loja ----------

        // Passo 1: recebe o arquivo, confere e mostra o que vai voltar
        public function restaurarDados(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("backup", "/configuracoes");

            if($_SERVER['REQUEST_METHOD'] !== "POST" || empty($_FILES['arquivo']) || $_FILES['arquivo']['error'] !== UPLOAD_ERR_OK){
                $error = isset($_FILES['arquivo']['error']) && in_array($_FILES['arquivo']['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE]) ? "O arquivo é maior que o limite de envio do servidor (upload_max_filesize no php.ini)." : "Escolha o arquivo .json do backup.";
                $this->flash("error", $error, "/configuracoes/backup");
            }

            $json = file_get_contents($_FILES['arquivo']['tmp_name']);

            try{
                $info = Restore::inspect($json);
            }catch(Throwable $e){
                $this->flash("error", $e->getMessage(), "/configuracoes/backup");
            }

            // Guarda o arquivo fora do site até a confirmação
            $dir = Backup::dir();
            if(!is_dir($dir)){
                @mkdir($dir, 0700, true);
            }
            $this->clearPendingRestore();
            $file = $dir.DIRECTORY_SEPARATOR."restaurar-".bin2hex(random_bytes(12)).".json";
            if(file_put_contents($file, $json) === false){
                $this->flash("error", "Não foi possível gravar o arquivo na pasta ".$dir.".", "/configuracoes/backup");
            }

            $_SESSION['restore_file'] = $file;
            $_SESSION['restore_csrf'] = bin2hex(random_bytes(16));

            unset($info['data']);
            $data = $info;
            $data['csrf'] = $_SESSION['restore_csrf'];
            $data['other_store'] = $info['loja_id'] && $info['loja_id'] != $_SESSION['id'];
            $data['title'] = "Restaurar backup - ".APP_NAME;
            $this->loadView("config/config_restore", $data);
        }

        // Passo 2: confirma com a senha e restaura
        public function confirmarRestauracao(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("backup", "/configuracoes");

            $file = isset($_SESSION['restore_file']) ? $_SESSION['restore_file'] : "";
            if($_SERVER['REQUEST_METHOD'] !== "POST" || $file === "" || !is_file($file)
                || empty($_POST['csrf']) || empty($_SESSION['restore_csrf']) || !hash_equals($_SESSION['restore_csrf'], (string) $_POST['csrf'])){
                $this->flash("error", "Envie o arquivo de novo para restaurar.", "/configuracoes/backup");
            }

            if(trim(isset($_POST['confirmacao']) ? $_POST['confirmacao'] : "") !== "RESTAURAR"){
                $this->flash("error", "Digite RESTAURAR para confirmar. Nada foi alterado.", "/configuracoes/backup");
            }

            $restore = new Restore();
            if(!$restore->passwordOk($_SESSION['user_id'], isset($_POST['senha']) ? (string) $_POST['senha'] : "")){
                $this->clearPendingRestore();
                $this->flash("error", "Senha incorreta. Nada foi alterado.", "/configuracoes/backup");
            }

            @set_time_limit(300);
            $info = Restore::inspect(file_get_contents($file));
            $this->clearPendingRestore();

            // Cópia dos dados atuais antes de substituir (fica na pasta de backups, fora do site)
            $backup = new Backup();
            $safety = Backup::dir().DIRECTORY_SEPARATOR."antes-da-restauracao-loja".(int) $_SESSION['id']."-".date("Y-m-d-His").".json";
            if(file_put_contents($safety, json_encode($backup->exportStore($_SESSION['id']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false){
                $this->flash("error", "Não foi possível salvar a cópia dos dados atuais antes de restaurar. Nada foi alterado.", "/configuracoes/backup");
            }

            try{
                $result = $restore->run($info['data'], $_SESSION['id']);
            }catch(Throwable $e){
                error_log("Restaurar backup: ".$e->getMessage());
                $this->flash("error", "A restauração falhou e nada foi alterado. Detalhe: ".$e->getMessage(), "/configuracoes/backup");
            }

            $parts = [];
            foreach($result['counts'] as $label => $total){
                $parts[] = $total." ".mb_strtolower($label);
            }
            Audit::log("backup_restaurado", null, "Arquivo de ".$info['gerado_em'].": ".implode(", ", $parts));

            $text = "Backup restaurado: ".implode(", ", array_slice($parts, 0, 6)).". Os dados de antes foram salvos em ".basename($safety).".";
            if($result['warnings']){
                $text .= " Atenção: ".implode(" ", $result['warnings']);
            }
            $this->flash("success", $text, "/configuracoes/backup");
        }

        private function clearPendingRestore(){
            if(!empty($_SESSION['restore_file']) && is_file($_SESSION['restore_file'])){
                @unlink($_SESSION['restore_file']);
            }
            unset($_SESSION['restore_file'], $_SESSION['restore_csrf']);
        }

        // ---------- WhatsApp ----------

        public function whatsapp(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Module::require("whatsapp");

            Access::require("config_integracoes", "/configuracoes");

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
                echo json_encode(["ok" => false, "offline" => true, "error" => "Sua sessão expirou. Entre de novo no sistema."]);
                exit();
            }

            if(!Module::has("whatsapp")){
                echo json_encode(["ok" => false, "status" => "erro", "error" => "O módulo WhatsApp automático não está ativo nesta loja."]);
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

            Module::require("whatsapp");

            Access::require("config_integracoes", "/configuracoes");

            $values = ["wa_enabled" => isset($_POST['wa_enabled']) ? "1" : "0"];

            foreach(array_merge(array_keys(ORDER_STATUS), ["alteracao", "via"]) as $status){
                $values[WhatsApp::autoKey($status)] = isset($_POST[WhatsApp::autoKey($status)]) ? "1" : "0";
            }

            Audit::log("config_salva", null, "WhatsApp: envio automático ".(isset($_POST['wa_enabled']) ? "ligado" : "desligado"));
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

            Access::require("config_integracoes", "/configuracoes");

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

            Audit::log("config_salva", null, "Servidor do WhatsApp");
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

            Module::require("whatsapp");

            Access::require("config_integracoes", "/configuracoes");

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

            Access::require("config_integracoes", "/configuracoes");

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

            Access::require("config_integracoes", "/configuracoes");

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

            Audit::log("config_salva", null, "E-mail (SMTP)");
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

            Access::require("config_integracoes", "/configuracoes");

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

            Access::require("config_integracoes", "/configuracoes");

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
