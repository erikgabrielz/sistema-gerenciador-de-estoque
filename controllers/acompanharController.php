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

                // Loja sem o módulo de acompanhamento: a página não mostra a O.S
                if(!empty($data['order']) && !Module::has("acompanhamento", $data['order']['user_created'])){
                    $data['order'] = false;
                    $data['message'] = "Esta loja não oferece o acompanhamento online. Fale com a loja para saber do seu aparelho.";
                }

                if(!empty($data['order'])){
                    $data['history'] = $order->getHistory($data['order']['id']);
                    $data['signed'] = (bool) $order->getSignature($data['order']['id']);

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
            $found = $order->getByTrackingCode($code);
            if(empty($found) || !Module::has("acompanhamento", $found['user_created'])){
                header("Location: /acompanhar/".$code);
                exit();
            }
            // Aprovar agora é assinando a O.S
            if($_POST['decision'] === "aprovar"){
                header("Location: /acompanhar/os/".$code."?aprovar=1#assinar");
                exit();
            }

            $result = $order->answerBudget($code, false, CLIENT_IP);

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

            echo json_encode(empty($result) || !Module::has("acompanhamento", $result['user_created']) ? ["found" => false] : [
                "found" => true,
                "status" => $result['status'],
                "updated" => count($order->getHistory($result['id']))
            ]);
        }

        // ---------- Via do cliente e assinatura ----------

        // Carrega a O.S completa pelo código (e a loja dona dela)
        private function loadCopy($code){
            $code = strtoupper(preg_replace("/[^A-Za-z0-9]/", "", $code));
            $order = new Order();
            $basic = $code === "" ? false : $order->getByTrackingCode($code);

            if(empty($basic) || !Module::has("acompanhamento", $basic['user_created'])){
                return false;
            }

            $owner = $basic['user_created'];
            $full = $order->getOrder($basic['id'], $owner);

            if(empty($full)){
                return false;
            }

            $orderPart = new OrderPart();
            $parts = $orderPart->getByOrder($basic['id']);
            $signature = $order->getSignature($basic['id']);

            return [
                "code" => $code,
                "order" => $full[0],
                "parts" => $parts,
                "owner" => $owner,
                "signature" => $signature ?: null,
                "signatureValid" => $signature ? hash_equals($signature['hash'], Order::signatureHash($full[0], $parts)) : true
            ];
        }

        // Via do cliente online: /acompanhar/os/CODIGO (dá para salvar em PDF e assinar com o dedo)
        public function os($code = ""){
            $copy = $this->loadCopy($code);

            if(!$copy){
                header("Location: /acompanhar/".preg_replace("/[^A-Za-z0-9]/", "", $code));
                exit();
            }

            $setting = new Setting();
            $data = $copy;
            $data['store'] = $setting->getAll($copy['owner']);
            $data['title'] = "O.S #".$copy['order']['id']." - ".$data['store']['store_name'];
            $data['message'] = isset($_SESSION['tracking_message']) ? $_SESSION['tracking_message'] : "";
            unset($_SESSION['tracking_message']);

            $this->loadView("orders/client_copy", $data);
        }

        // Recebe a assinatura desenhada pelo cliente
        public function assinar($code = ""){
            $copy = $this->loadCopy($code);

            if(!$copy || $_SERVER['REQUEST_METHOD'] !== "POST"){
                header("Location: /acompanhar");
                exit();
            }

            $back = "/acompanhar/os/".$copy['code'];
            $approving = $copy['order']['status'] == "aguardando_aprovacao";

            // Orçamento aguardando: só assina aprovando (a assinatura é a aprovação)
            if($approving && empty($_POST['approve'])){
                $_SESSION['tracking_message'] = "Para aprovar o orçamento, assine a O.S abaixo.";
                header("Location: ".$back."?aprovar=1#assinar");
                exit();
            }

            if($copy['signature'] && !$approving){
                $_SESSION['tracking_message'] = "Esta O.S já foi assinada.";
                header("Location: ".$back);
                exit();
            }

            if($copy['order']['status'] == "cancelada"){
                $_SESSION['tracking_message'] = "Esta O.S foi cancelada e não pode ser assinada.";
                header("Location: ".$back);
                exit();
            }

            $name = isset($_POST['name']) ? trim($_POST['name']) : "";
            $document = isset($_POST['document']) ? preg_replace("/[^0-9.\/-]/", "", $_POST['document']) : "";
            $image = isset($_POST['signature']) ? $_POST['signature'] : "";

            $error = "";
            if(mb_strlen($name) < 3){
                $error = "Digite o seu nome completo.";
            }elseif(!isset($_POST['agree'])){
                $error = "Marque que você leu e concorda com a O.S.";
            }elseif(!preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $image) || strlen($image) > 400000){
                $error = "Desenhe a sua assinatura no quadro.";
            }else{
                // Confere se é mesmo uma imagem PNG
                $binary = base64_decode(substr($image, 22), true);
                $info = $binary ? @getimagesizefromstring($binary) : false;

                if(!$info || $info[2] !== IMAGETYPE_PNG){
                    $error = "Assinatura inválida. Tente de novo.";
                }
            }

            if($error !== ""){
                $_SESSION['tracking_message'] = $error;
                header("Location: ".$back."#assinar");
                exit();
            }

            $order = new Order();
            $agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : "";

            if($approving){
                // Aprova o orçamento e grava a assinatura (a antiga, de um orçamento anterior, é substituída)
                if($order->answerBudget($copy['code'], true, CLIENT_IP) !== "aprovado"){
                    $_SESSION['tracking_message'] = "Este orçamento já foi respondido.";
                    header("Location: ".$back);
                    exit();
                }
                if($copy['signature']){
                    $order->deleteSignatureOf($copy['order']['id']);
                }
                // O conteúdo assinado é o da O.S aprovada
                $fresh = $order->getOrder($copy['order']['id'], $copy['owner']);
                $hashOrder = !empty($fresh) ? $fresh[0] : $copy['order'];
                $saved = $order->saveSignature($copy['order']['id'], $image, $name, $document, CLIENT_IP, $agent, Order::signatureHash($hashOrder, $copy['parts']));
                $_SESSION['tracking_message'] = $saved ? "Obrigado! Orçamento aprovado e O.S assinada. Vamos começar o serviço e você acompanha tudo por aqui." : "Orçamento aprovado, mas não foi possível salvar a assinatura. Tente assinar de novo.";
                header("Location: ".$back);
                exit();
            }

            $saved = $order->saveSignature($copy['order']['id'], $image, $name, $document, CLIENT_IP, $agent, Order::signatureHash($copy['order'], $copy['parts']));

            $_SESSION['tracking_message'] = $saved ? "Pronto! Sua O.S foi assinada. Você pode salvar esta via em PDF." : "Não foi possível salvar a assinatura. Tente de novo.";
            header("Location: ".$back);
        }
    }
