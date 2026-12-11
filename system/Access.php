<?php
    // Papéis da equipe e o que cada um pode fazer.
    // $_SESSION['id']      = loja (dono dos dados)
    // $_SESSION['user_id'] = pessoa logada
    // $_SESSION['role']    = dono | gerente | tecnico
    class Access{

        const ROLES = [
            "dono" => "Dono",
            "gerente" => "Gerente",
            "tecnico" => "Técnico"
        ];

        const ROLE_HINTS = [
            "dono" => "Acesso total, inclusive equipe, integrações e exportação de dados.",
            "gerente" => "Tudo do dia a dia, financeiro e relatórios. Não mexe na equipe nem nas integrações.",
            "tecnico" => "Ordens de serviço, clientes e consulta do estoque. Não vê financeiro nem configurações da loja."
        ];

        // Permissão => papéis que têm
        const PERMISSIONS = [
            "financeiro"          => ["dono", "gerente"],
            "relatorios"          => ["dono", "gerente"],
            "estoque_editar"      => ["dono", "gerente"],
            "os_apagar"           => ["dono", "gerente"],
            "clientes_apagar"     => ["dono", "gerente"],
            "cadastros"           => ["dono", "gerente"],
            "config_loja"         => ["dono", "gerente"],
            "config_integracoes"  => ["dono"],
            "equipe"              => ["dono"],
            "backup"              => ["dono"],
            "atividades"          => ["dono", "gerente"],
            "estornar"            => ["dono", "gerente"],
            "plano"               => ["dono"],
            "filiais"             => ["dono"],
            "parcerias"           => ["dono"]
        ];

        public static function role(){
            return isset($_SESSION['role']) && isset(self::ROLES[$_SESSION['role']]) ? $_SESSION['role'] : "dono";
        }

        public static function can($permission){
            if(!isset(self::PERMISSIONS[$permission])){
                return false;
            }

            return in_array(self::role(), self::PERMISSIONS[$permission]);
        }

        // Bloqueia a ação no servidor (não basta esconder o botão)
        public static function require($permission, $redirect = "/painel"){
            if(self::can($permission)){
                return;
            }

            if(!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], "application/json") !== false && strpos($_SERVER['HTTP_ACCEPT'], "text/html") === false)){
                header("Content-Type: application/json; charset=utf-8");
                http_response_code(403);
                echo json_encode(["ok" => false, "message" => "Seu perfil (".self::ROLES[self::role()].") não tem permissão para isso."]);
                exit();
            }

            $_SESSION['message'] = ["status" => "error", "text" => "Seu perfil (".self::ROLES[self::role()].") não tem permissão para acessar isso. Fale com o dono da loja."];
            header("Location: ".$redirect);
            exit();
        }

        public static function userId(){
            return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : (isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0);
        }
    }
?>
