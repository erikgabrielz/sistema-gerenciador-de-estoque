<?php
    // Cadastro público de uma loja nova (teste grátis dos módulos)
    class cadastroController extends Controller{

        public function index(){
            if(Setting::get("saas_signup_open", 0) !== "1"){
                $_SESSION['message'] = ["status" => "error", "text" => "O cadastro de novas lojas está fechado no momento."];
                header("Location: /login");
                exit();
            }
            if(empty($_SESSION['signup_csrf'])){
                $_SESSION['signup_csrf'] = bin2hex(random_bytes(32));
            }
            $data['title'] = "Criar conta grátis - ".APP_NAME;
            $data['old'] = isset($_SESSION['signup_old']) ? $_SESSION['signup_old'] : [];
            unset($_SESSION['signup_old']);
            $data['trialDays'] = (int) Setting::get("saas_trial_days", 0);
            $data['modules'] = (new Subscription())->modules(true);
            $data['csrfToken'] = $_SESSION['signup_csrf'];
            $this->loadView("signup/signup", $data);
        }

        public function salvar(){
            if(Setting::get("saas_signup_open", 0) !== "1" || $_SERVER['REQUEST_METHOD'] !== "POST"){
                header("Location: /login");
                exit();
            }

            $get = function($key, $max){ return mb_substr(trim(preg_replace("/\s+/", " ", (string) ($_POST[$key] ?? ""))), 0, $max); };
            $old = ["store" => $get("store", 80), "name" => $get("name", 50), "email" => strtolower($get("email", 100)), "user" => strtolower($get("user", 30)), "phone" => $get("phone", 20)];
            $_SESSION['signup_old'] = $old;
            $fail = function($text){ $_SESSION['message'] = ["status" => "error", "text" => $text]; header("Location: /cadastro"); exit(); };

            if(empty($_SESSION['signup_csrf']) || !hash_equals($_SESSION['signup_csrf'], (string) ($_POST['csrf_token'] ?? ""))){
                $fail("O formulário expirou. Tente de novo.");
            }
            // Campo escondido: robôs preenchem, pessoas não
            if(!empty($_POST['website'])){
                $fail("Não foi possível criar a conta.");
            }

            $users = new User();
            if($users->tooManyAttempts("#cadastro", CLIENT_IP)){
                $fail("Muitas tentativas. Aguarde 15 minutos.");
            }
            $users->addAttempt("#cadastro", CLIENT_IP);

            if(mb_strlen($old['store']) < 2) $fail("Informe o nome da loja.");
            if(mb_strlen($old['name']) < 2) $fail("Informe o seu nome.");
            if(!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $fail("Informe um e-mail válido (ele serve para recuperar a senha).");
            if(!preg_match("/^[a-z0-9._-]{3,30}$/", $old['user'])) $fail("Usuário: de 3 a 30 letras, números, ponto, hífen ou _ (sem espaços).");
            $password = (string) ($_POST['password'] ?? "");
            $problem = User::passwordProblem($password);
            if($problem) $fail($problem);
            if($password !== (string) ($_POST['confirm'] ?? "")) $fail("As senhas não conferem.");
            if(empty($_POST['terms'])) $fail("Para criar a conta, aceite os Termos de uso e a Política de privacidade.");

            $taken = $users->loginTaken($old['user'], $old['email']);
            if($taken){
                $fail($taken['user'] === $old['user'] ? "Esse usuário já existe. Escolha outro." : "Já existe uma conta com esse e-mail. Use \"Esqueceu a senha?\" no login.");
            }

            $id = $users->createOwner($old['name'], $old['user'], $old['email'], $password);
            if(!$id){
                $fail("Não foi possível criar a conta. Tente novamente.");
            }

            (new Setting())->save($id, ["store_name" => $old['store'], "store_phone" => $old['phone'], "store_whatsapp" => $old['phone'], "store_email" => $old['email']]);
            (new Subscription())->ensure($id);
            Audit::log("equipe", $id, "Loja criada pelo cadastro (aceitou os termos ".Legal::VERSION.")", $id, $id);

            unset($_SESSION['signup_old'], $_SESSION['signup_csrf']);
            $_SESSION['input-name'] = $old['user'];
            $_SESSION['message'] = ["status" => "success", "text" => "Conta da ".htmlspecialchars($old['store'])." criada! Entre com sua senha para começar. Você tem ".(int) Setting::get("saas_trial_days", 0)." dias para testar todos os módulos."];
            header("Location: /login");
        }
    }
?>
