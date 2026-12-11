<?php
    class Controller{
        public function loadView($viewName, $viewData = array()){
            extract($viewData);
            require_once("views/".$viewName.".php");
        }

        public function validLogin(){
            $response = false;

            if(isset($_COOKIE["token"]) && !empty($_COOKIE["token"])){
                $session = new Session();
                $session = $session->getSession($_COOKIE["token"]);

                // Conta desativada (ou loja desativada) derruba a sessão na hora
                if(!empty($session) && $session["ip"] == CLIENT_IP && (int) $session['status'] === 1 && (int) $session['store_status'] === 1){
                    $response = true;
                    // id = loja (dona dos dados); user_id = pessoa logada
                    $_SESSION['id'] = !empty($session['store_id']) ? (int) $session['store_id'] : (int) $session['user_id'];
                    $_SESSION['user_id'] = (int) $session['user_id'];
                    $_SESSION['role'] = !empty($session['store_id']) ? $session['role'] : "dono";

                    // Filiais: cria a estrutura (1ª vez) e define a filial de trabalho
                    new Branch();
                    Branch::current();
                    $_SESSION["user-logged"] = $session['user'];
                    $_SESSION["name"] = $session['name'];
                    $_SESSION["email"] = $session['email'];
                    $_SESSION["level"] = $session['level'];
                }else{
                    setcookie("token", false, time() - 14400, '/');
                    $_SESSION = array();
                    session_destroy();

                    header("Location: /");
                    exit();
                }
            }

            return $response;
        }
    }
?>