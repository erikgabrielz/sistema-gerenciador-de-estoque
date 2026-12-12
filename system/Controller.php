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
                    $branch = new Branch();
                    // Uma vez por sessão: garante a Matriz e põe nela o que ficou sem filial (ex.: dados antigos importados)
                    if(empty($_SESSION['branch_checked'])){
                        $branch->ensureMain($_SESSION['id']);
                        $_SESSION['branch_checked'] = 1;
                    }
                    Branch::current();
                    $_SESSION["user-logged"] = $session['user'];
                    $_SESSION["name"] = $session['name'];
                    $_SESSION["email"] = $session['email'];
                    $_SESSION["level"] = $session['level'];
                }else{
                    setcookie("token", "", [
                        "expires" => time() - 14400,
                        "path" => "/",
                        "secure" => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== "off",
                        "httponly" => true,
                        "samesite" => "Lax"
                    ]);
                    unset($_COOKIE["token"]);
                    $_SESSION = array();
                    session_regenerate_id(true);
                }
            }

            return $response;
        }
    }
?>
