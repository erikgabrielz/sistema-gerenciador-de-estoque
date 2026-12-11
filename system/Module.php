<?php
    // Atalho para os módulos contratados pela loja logada
    class Module{

        const NAMES = [
            "estoque" => "Estoque e PDV",
            "financeiro" => "Financeiro e caixa",
            "whatsapp" => "WhatsApp automático",
            "acompanhamento" => "Acompanhamento em tempo real",
            "antivirus" => "App de remoção de vírus",
            "filiais" => "Filiais"
        ];

        public static function has($key, $store = null){
            return Subscription::has($key, $store);
        }

        // Página de um módulo não contratado: leva para "Plano e módulos"
        public static function require($key){
            if(self::has($key)){
                return;
            }

            $name = self::NAMES[$key] ?? $key;
            $text = "O módulo \"".$name."\" não está ativo na sua loja.".(Access::can("equipe") ? " Ative em Plano e módulos." : " Peça para o dono da loja ativar.");

            if(!empty($_SERVER['HTTP_X_REQUESTED_WITH'])){
                header("Content-Type: application/json; charset=utf-8");
                http_response_code(402);
                echo json_encode(["ok" => false, "message" => $text]);
                exit();
            }

            $_SESSION['message'] = ["status" => "error", "text" => $text];
            header("Location: ".(Access::can("equipe") ? "/configuracoes/plano" : "/painel"));
            exit();
        }
    }
?>
