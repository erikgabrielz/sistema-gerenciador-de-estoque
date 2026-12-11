<?php
    // Página pública de acompanhamento da O.S (não precisa de login)
    // Ex.: /acompanhar/A7K9X2PQ
    class acompanharController extends Controller{

        public function index($code = ""){
            $data['title'] = "Acompanhar serviço - ".APP_NAME;
            $data['code'] = strtoupper(preg_replace("/[^A-Za-z0-9]/", "", $code));
            $data['order'] = false;
            $data['history'] = [];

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
                }
            }

            $this->loadView("orders/tracking", $data);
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
