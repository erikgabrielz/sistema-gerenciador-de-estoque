<?php
    class termosController extends Controller{
        public function index(){
            $data = ["title" => "Termos de uso - ".APP_NAME, "heading" => "Termos de uso", "sections" => Legal::terms()];
            $this->loadView("legal/page", $data);
        }

        // Dono da loja aceita a versão nova dos termos (data, hora, IP e versão ficam registrados)
        public function aceitar(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }
            $back = isset($_POST['back']) && is_string($_POST['back']) && preg_match("#^/[^/]#", $_POST['back']) ? $_POST['back'] : "/";
            if($_SERVER['REQUEST_METHOD'] !== "POST" || empty($_POST['agree']) || empty($_POST['csrf_token']) || empty($_SESSION['terms_csrf']) || !hash_equals($_SESSION['terms_csrf'], (string) $_POST['csrf_token']) || Access::role() !== "dono"){
                header("Location: ".$back);
                exit();
            }
            (new User())->acceptTerms(Access::userId(), Legal::VERSION);
            $_SESSION['terms_ok'] = Legal::VERSION;
            Audit::log("termos_aceitos", null, "Aceitou os termos e a política de privacidade versão ".Legal::VERSION." (IP ".CLIENT_IP.")");
            header("Location: ".$back);
        }
    }
?>
