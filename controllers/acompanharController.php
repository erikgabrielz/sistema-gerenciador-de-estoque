<?php
    // Página pública de acompanhamento da O.S (não precisa de login)
    // Ex.: /acompanhar/A7K9X2PQ
    class acompanharController extends Controller{

        public function index($code = ""){
            $data['title'] = "Acompanhar serviço - ".APP_NAME;
            $data['code'] = strtoupper(preg_replace("/[^A-Za-z0-9]/", "", $code));
            $data['order'] = false;
            $data['history'] = [];
            $data['store'] = Setting::DEFAULTS;
            $data['logo'] = BASE_URL."/assets/media/tool.png";
            $data['message'] = isset($_SESSION['tracking_message']) ? $_SESSION['tracking_message'] : "";
            unset($_SESSION['tracking_message']);

            // Busca pelo formulário da própria página
            if(empty($data['code']) && isset($_GET['codigo'])){
                $code = strtoupper(preg_replace("/[^A-Za-z0-9]/", "", $_GET['codigo']));
                header("Location: /acompanhar/".$code);
                exit();
            }

            if(!empty($data['code'])){
                $order = new Order();
                $data['order'] = $order->getByTrackingCode($data['code']);

                if(!empty($data['order'])){
                    $data['history'] = $order->getHistory($data['order']['id']);

                    // Configurações da loja dona da O.S (nome, logo, contatos)
                    $setting = new Setting();
                    $data['store'] = $setting->getAll($data['order']['user_created']);
                    $data['logo'] = Setting::logoUrl($data['order']['user_created']);
                }
            }

            $this->loadView("orders/tracking", $data);
        }

        // Cliente aprova ou recusa o orçamento (formulário da página de acompanhamento)
        public function responder($code = ""){
            $code = strtoupper(preg_replace("/[^A-Za-z0-9]/", "", $code));

            if($_SERVER['REQUEST_METHOD'] !== "POST" || !isset($_POST['decision'])){
                header("Location: /acompanhar/".$code);
                exit();
            }

            $order = new Order();
            $result = $order->answerBudget($code, $_POST['decision'] === "aprovar", CLIENT_IP);

            // Recado para mostrar na página depois de redirecionar
            $_SESSION['tracking_message'] = $result === "aprovado"
                ? "Obrigado! Orçamento aprovado. Vamos começar o serviço e você acompanha tudo por aqui."
                : ($result === "recusado" ? "Orçamento recusado. A loja vai entrar em contato para combinar a retirada do aparelho." : "Este orçamento já foi respondido.");

            header("Location: /acompanhar/".$code);
        }

        // Usado pela página para saber se o status mudou (atualização automática)
        public function status($code = ""){
            header("Content-Type: application/json; charset=utf-8");

            $order = new Order();
            $result = $order->getByTrackingCode(preg_replace("/[^A-Za-z0-9]/", "", $code));

            echo json_encode(empty($result) ? ["found" => false] : [
                "found" => true,
                "status" => $result['status'],
                "updated" => count($order->getHistory($result['id']))
            ]);
        }
    }
?>
