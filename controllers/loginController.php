<?php
    class loginController extends Controller{
        public function index(){

            if($this->validLogin()){
                header("Location: /");
                exit(); 
            }

            $data['title'] = "Login - ".APP_NAME;
            $this->loadView("login/login", $data);
        }

        public function auth(){

            if($this->validLogin()){
                header("Location: /");
                exit(); 
            }

            $login = isset($_POST['user']) ? trim($_POST['user']) : "";
            $pass = isset($_POST['password']) ? (string) $_POST['password'] : "";
            $ip = substr(CLIENT_IP, 0, 45);

            $_SESSION['input-name'] = $login;
            $_SESSION['user-message'] = "";
            $_SESSION['password-message'] = "";

            if($login === "" || $pass === ""){
                $_SESSION['user-message'] = $login === "" ? "Digite o usuário ou e-mail." : "";
                $_SESSION['password-message'] = $pass === "" ? "Digite a senha." : "";
                header("Location: /login");
                exit();
            }

            $userModel = new User();

            // Muitas tentativas erradas: espera 15 minutos (protege contra quem tenta adivinhar a senha)
            if($userModel->tooManyAttempts($login, $ip)){
                $_SESSION['password-message'] = "Muitas tentativas erradas. Aguarde 15 minutos ou use \"Esqueceu a senha?\".";
                header("Location: /login");
                exit();
            }

            $user = $userModel->getByLogin($login);

            // Senhas antigas foram gravadas com addslashes: aceita e já regrava do jeito certo
            $valid = false;
            $legacy = false;
            if($user){
                if(password_verify($pass, $user['password'])){
                    $valid = true;
                }elseif(password_verify(addslashes($pass), $user['password'])){
                    $valid = true;
                    $legacy = true;
                }
            }

            // Mesma mensagem para usuário inexistente e senha errada (não revela quem tem conta)
            if(!$valid){
                $userModel->addAttempt($login, $ip);
                $_SESSION['password-message'] = "Usuário ou senha incorretos.";
                header("Location: /login");
                exit();
            }

            if($user['status'] == 0){
                $_SESSION['user-message'] = "A conta está desativada!";
                header("Location: /login");
                exit();
            }

            // Funcionário: a loja (conta do dono) também precisa estar ativa
            $store = User::storeOf($user);
            if($store !== (int) $user['id']){
                $owner = $userModel->getById($store);
                if(!$owner || (int) $owner['status'] !== 1){
                    $_SESSION['user-message'] = "A conta da loja está desativada.";
                    header("Location: /login");
                    exit();
                }
            }

            $userModel->clearAttempts($login);

            if($legacy || password_needs_rehash($user['password'], PASSWORD_DEFAULT)){
                $userModel->updatePassword($user['id'], password_hash($pass, PASSWORD_DEFAULT));
            }

            $token = bin2hex(random_bytes(32));
            $expires_at = date("Y-m-d H:i:s", strtotime("+4 hours"));

            $session = new Session();

            if(!$session->add($user['id'], CLIENT_IP, $token, $expires_at)){
                $_SESSION['message'] = [
                    "status" => "error",
                    "text" => "Operação não realizada. Tente novamente!"
                ];
                header("Location: /login");
                exit();
            }

            // Nova sessão a cada login (evita fixação de sessão)
            session_regenerate_id(true);
            unset($_SESSION['input-name'], $_SESSION['user-message'], $_SESSION['password-message']);

            setcookie("token", $token, [
                "expires" => time() + 14400,
                "path" => "/",
                "secure" => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== "off",
                "httponly" => true,
                "samesite" => "Lax"
            ]);

            $_SESSION['id'] = $store;
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['role'] = $store === (int) $user['id'] ? "dono" : $user['role'];
            $_SESSION["user-logged"] = $user['user'];
            $_SESSION["name"] = $user['name'];
            $_SESSION["email"] = $user['email'];
            $_SESSION["level"] = $user['level'];

            Audit::log("login", null, "", $store, (int) $user['id']);

            // Veio do app de remoção de vírus: volta para a tela de liberação do computador
            $next = isset($_SESSION['after_login']) ? (string) $_SESSION['after_login'] : "";
            unset($_SESSION['after_login']);
            if(preg_match('#^/desktop/autorizar\?[A-Za-z0-9=&%._+-]+$#', $next)){
                header("Location: ".$next);
                exit();
            }

            header("Location: /painel");
        }

        public function logout(){

            if(!$this->validLogin()){
                header("Location: /");
                exit(); 
            }

            $session = new Session();
            $session = $session->delete($_COOKIE['token']);

            if($session){
                setcookie("token", false, time() - 14400, '/');
                $_SESSION = array();
                session_destroy();
            }else{
                $_SESSION['message'] = [
                    "status" => "error",
                    "text" => "Operação não realizada. Tente novamente!"
                ];
            }

            header("Location: /");
        }

        public function isLogged(){
            echo json_encode($this->validLogin());
        }

    }
?>