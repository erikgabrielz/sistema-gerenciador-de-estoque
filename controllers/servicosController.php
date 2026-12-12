<?php
    class servicosController extends Controller{

        // Usados por entregar(): libera a entrega com saldo em aberto e completa a mensagem
        private $allowOpenBalance = false;
        private $deliveryNote = "";

        public function __construct(){
            // Garante que as tabelas da O.S existam antes de qualquer tela de serviços
            new Order();
        }
        public function index(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $data['title'] = "Ordens de Serviço - ".APP_NAME;
            $this->loadView("orders/orders", $data);
        }

        public function getOrders($id = ""){
            $return = [
                "status" => 204,
                "data" => "Nenhuma ordem de serviço cadastrada!"
            ];

            if(!$this->validLogin()){
                echo json_encode($return);
                exit();
            }

            $order = new Order();
            $order = $order->getOrder($id, $_SESSION['id']);

            if(!empty($order)){
                $return = $order;
            }

            echo json_encode($return);
        }

        // $client (opcional): já deixa o cliente selecionado, ex.: /servicos/newOrder/5
        public function newOrder ($client_id = "") {
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $client = new Client();
            $data['clients'] = $client->getClient("", $_SESSION['id']);

            $product = new Product();
            $data['models'] = $product->getProduct();

            $data['team'] = $this->teamForForm();
            $data['current'] = [
                "client" => $client_id,
                // Técnico já abre a O.S no próprio nome
                "technician" => Access::role() == "tecnico" ? Access::userId() : "",
                "deadline" => date("Y-m-d", strtotime("+".(int) Setting::get("deadline_days")." days"))
            ];
            $data['parts'] = [];
            $data['stock'] = $this->getStockForParts();
            $data['partnerStock'] = $this->getPartnerStockForParts();
            $data['partnersConsultOnly'] = Module::has("estoque") ? array_map(function($p){ return $p['store_name'] ?: "Empresa parceira"; }, (new Partnership())->consultOnly($_SESSION['id'])) : [];

            $data['title'] = "Nova O.S - ".APP_NAME;
            $this->loadView("orders/new_order", $data);
        }

        public function addOrder() {
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            $data = $this->getFormData();

            if($data === false){
                header("Location: /servicos/newOrder");
                exit();
            }

            // Com "enviar orçamento para aprovação", a O.S começa aguardando o cliente aprovar
            $data['status'] = isset($_POST['send_budget']) ? "aguardando_aprovacao" : "aberta";

            // Sinal (adiantamento) na abertura
            $deposit = Payment::parseLines(
                isset($_POST['sinal_method']) ? (array) $_POST['sinal_method'] : [],
                isset($_POST['sinal_amount']) ? (array) $_POST['sinal_amount'] : [],
                isset($_POST['sinal_installments']) ? (array) $_POST['sinal_installments'] : []
            );
            if(!empty($deposit)){
                if(Payment::total($deposit) > $data['price'] && $data['price'] > 0){
                    $_SESSION['message']['text'] = "O sinal não pode ser maior que o valor da O.S.";
                    header("Location: /servicos/newOrder");
                    exit();
                }
                if(Payment::blockedByClosedCash()){
                    $_SESSION['message']['text'] = "Abra o caixa do dia antes de receber o sinal.";
                    header("Location: /servicos/newOrder");
                    exit();
                }
            }

            $order = new Order();
            $order_id = $order->add($data);

            if($order_id && !empty($deposit)){
                (new Payment())->add("os", $order_id, "sinal", $deposit);
                Audit::log("os_pagamento", $order_id, "Sinal: ".Payment::describe($deposit));
            }

            if($order_id){
                Audit::log("os_criada", $order_id, mb_substr(trim($data['service']), 0, 120));

                $orderPart = new OrderPart();
                $orderPart->replace($order_id, $this->getFormParts(), $this->getFormExtraParts(), $this->getFormParts("partner_parts"));

                $orderPhoto = new OrderPhoto();
                $orderPhoto->upload($order_id, isset($_FILES['photos']) ? $_FILES['photos'] : []);

                // Mensagem automática no WhatsApp (se estiver ligada em Configurações > WhatsApp)
                $whatsapp = new WhatsApp();
                $sent = $whatsapp->notifyOrder($order_id, $_SESSION['id']);

                // Via do cliente para conferir e assinar
                $copy = $whatsapp->sendCopy($order_id, $_SESSION['id'], true);
                if($copy !== null){
                    $sent = $sent === null ? $copy : $sent;
                    if(!$copy['ok'] && $sent['ok']){
                        $sent = $copy;
                    }
                }

                $hint = $data['status'] == "aguardando_aprovacao" && ($sent === null || !$sent['ok']) ? " Envie o link pelo WhatsApp para o cliente aprovar o orçamento." : "";

                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Ordem de serviço #".$order_id." cadastrada com sucesso!".$hint.WhatsApp::feedback($sent).Partnership::noticeText(OrderPart::$partnerNotices)
                ];
            }

            header("Location: /servicos");
        }

        public function edit($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            if(empty($id)){
                header("Location: /servicos");
                exit();
            }

            $order = new Order();
            $data['order'] = $order->getOrder($id, $_SESSION['id']);

            if(empty($data['order'])){
                $_SESSION['message'] = [
                    "status" => "error",
                    "text" => "Ordem de serviço não encontrada."
                ];
                header("Location: /servicos");
                exit();
            }

            if(in_array($data['order'][0]['status'], ORDER_FINISHED)){
                $_SESSION['message'] = [
                    "status" => "error",
                    "text" => "Uma O.S concluída não pode mais ser editada."
                ];
                header("Location: /servicos");
                exit();
            }

            $client = new Client();
            $data['clients'] = $client->getClient("", $_SESSION['id']);

            $product = new Product();
            $data['models'] = $product->getProduct() ?: [];

            // Mantém o modelo atual na lista mesmo se foi ocultado/desativado
            $currentModel = (int) $data['order'][0]['product'];
            if(!in_array($currentModel, array_map("intval", array_column($data['models'], "id")))){
                $model = $product->find($currentModel);
                if($model) $data['models'][] = $model;
            }

            $orderPart = new OrderPart();
            $data['parts'] = $orderPart->getByOrder($id);
            $data['stock'] = $this->getStockForParts();
            $data['partnerStock'] = $this->getPartnerStockForParts();
            $data['partnersConsultOnly'] = Module::has("estoque") ? array_map(function($p){ return $p['store_name'] ?: "Empresa parceira"; }, (new Partnership())->consultOnly($_SESSION['id'])) : [];
            $data['team'] = $this->teamForForm($data['order'][0]['technician']);

            $orderPhoto = new OrderPhoto();
            $data['photos'] = $orderPhoto->getByOrder($id);

            $data['title'] = "Editar O.S - ".APP_NAME;
            $this->loadView("orders/edit_order", $data);
        }

        public function update($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(empty($id)){
                header("Location: /servicos");
                exit();
            }

            $data = $this->getFormData();

            if($data === false){
                header("Location: /servicos/edit/".$id);
                exit();
            }

            $order = new Order();
            $current = $order->getOrder($id, $_SESSION['id']);

            if(empty($current) || in_array($current[0]['status'], ORDER_FINISHED)){
                $_SESSION['message']['text'] = "Esta O.S não pode ser editada.";
                header("Location: /servicos");
                exit();
            }

            $before = $current[0];

            if($order->save($data, $id)){
                $changed = $this->describeChanges($before, $data);
                if((int) $before['technician'] !== (int) $data['technician']){
                    $changed[] = "Técnico: ".($data['technician'] ? (new User())->getById($data['technician'])['name'] : "ninguém");
                }
                Audit::log("os_editada", $id, empty($changed) ? "" : implode(" · ", $changed));

                $orderPart = new OrderPart();
                $orderPart->replace($id, $this->getFormParts(), $this->getFormExtraParts(), $this->getFormParts("partner_parts"));

                $orderPhoto = new OrderPhoto();
                if(isset($_POST['delete_photos']) && is_array($_POST['delete_photos'])){
                    $orderPhoto->deleteMany($id, $_POST['delete_photos']);
                }
                $orderPhoto->upload($id, isset($_FILES['photos']) ? $_FILES['photos'] : []);

                $text = "O.S #".$id." atualizada!";
                $whatsapp = new WhatsApp();

                // Novo orçamento: volta para o cliente aprovar e manda a mensagem de orçamento
                if(isset($_POST['new_budget']) && $order->requestNewBudget($id)){
                    $text = "Novo orçamento da O.S #".$id." enviado para aprovação do cliente.".WhatsApp::feedback($whatsapp->notifyOrder($id, $_SESSION['id']));
                }elseif(isset($_POST['notify_changes'])){
                    $changes = $this->describeChanges($before, $data);

                    if(!empty($changes)){
                        $sent = $whatsapp->notifyChanges($id, $_SESSION['id'], $changes);
                        $text .= $sent === null ? "" : ($sent['ok'] ? " O cliente foi avisado das alterações no WhatsApp." : " WhatsApp não enviado: ".$sent['error']);
                    }
                }

                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => $text.Partnership::noticeText(OrderPart::$partnerNotices)
                ];
            }

            header("Location: /servicos");
        }

        public function status($id = "", $status = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(empty($id) || !array_key_exists($status, ORDER_STATUS)){
                header("Location: /servicos");
                exit();
            }

            $order = new Order();
            $current = $order->getOrder($id, $_SESSION['id']);

            if(empty($current)){
                header("Location: /servicos");
                exit();
            }

            $from = $current[0]['status'];

            // Concluída só pode virar "entregue" (já gerou baixa e venda); entregue não muda mais
            if(in_array($from, ORDER_FINISHED) && !($from == "concluida" && $status == "entregue")){
                $_SESSION['message']['text'] = "Esta ordem de serviço já foi concluída.";
                header("Location: /servicos");
                exit();
            }

            // Só entrega o que está pronto
            if($status == "entregue" && $from != "concluida"){
                $_SESSION['message']['text'] = "Só é possível entregar uma O.S que está pronta para retirada.";
                header("Location: /servicos");
                exit();
            }

            // Com valor em aberto, a entrega passa pela tela de pagamento (Entregar e receber)
            if($status == "entregue" && !$this->allowOpenBalance && round((float) $current[0]['price'] - (float) $current[0]['paid'], 2) > 0){
                $_SESSION['message']['text'] = "Registre o pagamento ao entregar a O.S #".(int) $id." (botão Entregar).";
                header("Location: /servicos");
                exit();
            }

            // Ao concluir, dá baixa das peças no estoque. Se faltar alguma, não conclui.
            if($status == "concluida"){
                $orderPart = new OrderPart();
                $consumed = $orderPart->consumeStock($id);

                if($consumed !== true){
                    $_SESSION['message']['text'] = "Não foi possível concluir: estoque insuficiente de \"".$consumed."\". Ajuste as peças da O.S ou o estoque.";
                    header("Location: /servicos");
                    exit();
                }
            }

            if($order->updateStatus($id, $status)){
                Audit::log("os_status", $id, ORDER_STATUS[$from]." → ".ORDER_STATUS[$status]);

                // Cancelou: as peças reservadas em lojas parceiras ficam livres de novo
                if($status == "cancelada"){
                    (new OrderPart())->releasePartnerParts($id);
                }

                if($status == "entregue"){
                    $order->setPaymentTracked($id);
                }

                // Ao concluir, só as peças do estoque usadas entram como venda
                // (uma venda por unidade, pelo valor unitário do estoque, igual à venda pela tela de Estoque).
                // O valor do serviço aparece nos cartões de serviços do financeiro.
                if($status == "concluida"){
                    $sale = new Sale();

                    foreach($orderPart->getByOrder($id) as $part){
                        // Peça fora do estoque ou do estoque de um parceiro não conta como venda desta loja
                        if($part['stock_id'] == 0 || !empty($part['partner_store'])){
                            continue;
                        }

                        for($i = 0; $i < $part['quantity']; $i++){
                            $sale->add($part['cost'], $part['stock_id'], $id);
                        }
                    }
                }

                $whatsapp = new WhatsApp();
                $sent = $whatsapp->notifyOrder($id, $_SESSION['id']);

                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "O.S #".$id." marcada como \"".ORDER_STATUS[$status]."\".".$this->deliveryNote.WhatsApp::feedback($sent).Partnership::noticeText(OrderPart::$partnerNotices)
                ];
            }

            header("Location: /servicos");
        }

        // Tudo da O.S para o modal de detalhes (cliente, peças, fotos, checklist, histórico)
        public function detalhes($id = ""){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin() || empty($id)){
                echo json_encode(["found" => false]);
                exit();
            }

            $order = new Order();
            $result = $order->getOrder((int) $id, $_SESSION['id']);

            if(empty($result)){
                echo json_encode(["found" => false]);
                exit();
            }

            $orderPart = new OrderPart();
            $orderPhoto = new OrderPhoto();

            $photos = array_map(function($photo){
                return BASE_URL."/".$photo['file'];
            }, $orderPhoto->getByOrder($id));

            echo json_encode([
                "found" => true,
                "order" => $result[0],
                "parts" => $orderPart->getByOrder($id),
                "photos" => $photos,
                "history" => $order->getHistory($id),
                "returns" => $order->warrantyReturns($id),
                "signature" => $this->signatureSummary($order, $result[0], $orderPart->getByOrder($id)),
                "deny_reasons" => Order::WARRANTY_DENY_REASONS,
                "whatsapp" => (new WhatsApp())->byOrder($id),
                "payments" => (new Payment())->bySource("os", $id),
                "balance" => Order::balance($result[0]),
                "checklist_items" => Setting::checklistItemsFor(json_decode((string) $result[0]['checklist'], true))
            ]);
        }

        // Cliente aprovou o orçamento por telefone/pessoalmente
        public function aprovar($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $order = new Order();

            if(!empty($id) && $order->approveManually($id)){
                $whatsapp = new WhatsApp();
                $sent = $whatsapp->notifyOrder($id, $_SESSION['id']);

                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Orçamento da O.S #".$id." aprovado. A O.S voltou para a fila como \"Aberta\".".WhatsApp::feedback($sent)
                ];
            }else{
                $_SESSION['message'] = [
                    "status" => "error",
                    "text" => "Esta O.S não está aguardando aprovação."
                ];
            }

            header("Location: /servicos");
        }

        public function delete($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("os_apagar", "/servicos");

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(!empty($id)){
                $order = new Order();
                $old = $order->getOrder($id, $_SESSION['id']);

                // O.S ainda em aberto com peça reservada em loja parceira: avisa que a reserva caiu
                if(!empty($old) && !in_array($old[0]['status'], ORDER_FINISHED) && $old[0]['status'] != "cancelada"){
                    (new OrderPart())->releasePartnerParts((int) $id);
                }

                if(!empty($old) && $order->delete($id)){
                    Audit::log("os_apagada", $id, $old[0]['name']." · ".$old[0]['model']." · ".mb_substr($old[0]['service'], 0, 80));
                    $_SESSION['message'] = [
                        "status" => "success",
                        "text" => "Operação realizada com sucesso!".Partnership::noticeText(OrderPart::$partnerNotices)
                    ];
                }
            }

            header("Location: /servicos");
        }

        public function imprimir($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $order = new Order();
            $data['order'] = $order->getOrder($id, $_SESSION['id']);

            if(empty($id) || empty($data['order'])){
                header("Location: /servicos");
                exit();
            }

            $data['order'] = $data['order'][0];

            $orderPart = new OrderPart();
            $data['parts'] = $orderPart->getByOrder($id);

            $signature = $order->getSignature($id);
            $data['signature'] = $signature ?: null;
            $data['signatureValid'] = $signature ? hash_equals($signature['hash'], Order::signatureHash($data['order'], $data['parts'])) : true;
            $data['title'] = "O.S #".$id." - ".APP_NAME;
            $this->loadView("orders/print_order", $data);
        }

        // Itens do estoque para o seletor de peças
        // Assinatura para o modal de detalhes (sem a imagem inteira se não precisar)
        private function signatureSummary($order, $item, $parts){
            $signature = $order->getSignature($item['id']);

            if(!$signature){
                return null;
            }

            // Técnico: assina depois do cliente com a assinatura cadastrada em Minha conta
            $mine = (new User())->signatureOf(Access::userId());
            $canTech = empty($signature['tech_user_id']) && $this->canSignAsTechnician($item);

            return [
                "name" => $signature['name'],
                "created" => $signature['created'],
                "ip" => $signature['ip'],
                "image" => $signature['image'],
                "code" => strtoupper(substr($signature['hash'], 0, 12)),
                "valid" => hash_equals($signature['hash'], Order::signatureHash($item, $parts)),
                "tech" => empty($signature['tech_user_id']) ? null : [
                    "name" => $signature['tech_name'],
                    "image" => $signature['tech_image'],
                    "signed_at" => $signature['tech_signed_at']
                ],
                "can_tech_sign" => $canTech,
                "has_own_signature" => (bool) $mine
            ];
        }

        // Manda a via do cliente (link para ver, salvar e assinar) pelo WhatsApp automático
        public function enviarVia($id = ""){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin() || empty($id)){
                echo json_encode(["ok" => false, "error" => "Sessão expirada."]);
                exit();
            }

            $whatsapp = new WhatsApp();
            $result = $whatsapp->sendCopy((int) $id, $_SESSION['id']);

            echo json_encode($result === null ? ["ok" => false, "error" => "manual"] : $result);
        }

        // Apaga a assinatura para o cliente assinar de novo (ex.: O.S alterada depois)
        // Quem pode assinar como técnico: o técnico responsável pela O.S, o dono ou o gerente
        private function canSignAsTechnician($item){
            return in_array(Access::role(), ["dono", "gerente"]) || (int) ($item['technician'] ?? 0) === (int) Access::userId();
        }

        // Técnico assina a O.S (depois do cliente) usando a assinatura cadastrada
        public function assinarTecnico($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $order = new Order();
            $result = $order->getOrder((int) $id, $_SESSION['id']);
            if(empty($result)){
                $this->flash("error", "O.S não encontrada.");
            }
            $item = $result[0];

            $signature = $order->getSignature((int) $id);
            if(!$signature){
                $this->flash("error", "O cliente ainda não assinou a O.S #".(int) $id.". O técnico assina depois do cliente.");
            }
            if(!empty($signature['tech_user_id'])){
                $this->flash("error", "A O.S #".(int) $id." já foi assinada pelo técnico.");
            }
            if(!$this->canSignAsTechnician($item)){
                $this->flash("error", "Só o técnico responsável pela O.S (ou o dono/gerente) pode assinar como técnico.");
            }

            $mine = (new User())->signatureOf(Access::userId());
            if(!$mine){
                $this->flash("error", "Cadastre a sua assinatura em Configurações > Minha conta para assinar as O.S.", "/configuracoes#minha-assinatura");
            }

            $parts = (new OrderPart())->getByOrder((int) $id);
            $name = (string) ($_SESSION['name'] ?? "");
            if($order->saveTechSignature((int) $id, Access::userId(), $name, $mine['signature'], CLIENT_IP, Order::signatureHash($item, $parts))){
                Audit::log("os_assinatura_tecnico", (int) $id, "Assinou como técnico");
                $this->flash("success", "O.S #".(int) $id." assinada por você como técnico.");
            }
            $this->flash("error", "Não foi possível assinar a O.S #".(int) $id.".");
        }

        public function apagarAssinatura($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $order = new Order();

            if($order->deleteSignature((int) $id)){
                Audit::log("os_assinatura_removida", (int) $id);
                $this->flash("success", "Assinatura da O.S #".(int) $id." removida. Envie a via de novo para o cliente assinar.");
            }

            $this->flash("error", "Esta O.S não tem assinatura.");
        }

        // O que mudou na O.S e interessa ao cliente (prazo, valor, serviço)
        private function describeChanges($before, $after){
            $changes = [];
            $date = function($value){ return $value ? date("d/m/Y", strtotime($value)) : "sem data"; };
            $money = function($value){ return "R$ ".number_format((float) $value, 2, ",", "."); };

            $oldDeadline = empty($before['deadline']) ? null : substr($before['deadline'], 0, 10);
            $newDeadline = empty($after['deadline']) ? null : substr($after['deadline'], 0, 10);

            if($oldDeadline !== $newDeadline && $newDeadline !== null){
                $changes[] = "Nova previsão de entrega: ".$date($newDeadline).($oldDeadline ? " (antes ".$date($oldDeadline).")" : "");
            }

            if(round((float) $before['price'], 2) != round((float) $after['price'], 2)){
                $changes[] = "Valor do serviço: ".$money($after['price'])." (antes ".$money($before['price']).")";
            }

            if(trim((string) $before['service']) !== trim((string) $after['service'])){
                $changes[] = "Serviço: ".trim($after['service']);
            }

            return $changes;
        }

        // ---------- Pagamentos ----------

        // Entregar e receber: pagamento do restante + marca como entregue
        public function entregar($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $order = new Order();
            $current = $order->getOrder((int) $id, $_SESSION['id']);
            if(empty($current) || $current[0]['status'] != "concluida"){
                $this->flash("error", "Só é possível entregar uma O.S que está pronta para retirada.");
            }

            $balance = round((float) $current[0]['price'] - (float) $current[0]['paid'], 2);
            $lines = $this->paymentLines();
            $total = Payment::total($lines);
            $leaveOpen = !empty($_POST['leave_open']);

            if($total > $balance + 0.001){
                $this->flash("error", "O valor recebido (R$ ".number_format($total, 2, ",", ".").") é maior que o que falta (R$ ".number_format($balance, 2, ",", ".")."). Para troco, informe só o valor da O.S.");
            }
            if($total + 0.001 < $balance && !$leaveOpen){
                $this->flash("error", "Faltam R$ ".number_format($balance - $total, 2, ",", ".").". Complete o pagamento ou marque \"o cliente vai pagar depois\".");
            }
            if($total > 0 && Payment::blockedByClosedCash($current[0]['branch_id'])){
                $this->flash("error", "Abra o caixa do dia antes de receber.");
            }

            if($total > 0){
                (new Payment())->add("os", $id, "entrega", $lines);
                Audit::log("os_pagamento", (int) $id, "Na entrega: ".Payment::describe($lines));
            }

            $left = round($balance - $total, 2);
            $this->deliveryNote = ($total > 0 ? " Recebido: ".Payment::describe($lines)."." : "").($left > 0 ? " Ficou a receber: R$ ".number_format($left, 2, ",", ".")."." : "");
            $this->allowOpenBalance = true;
            $this->status((int) $id, "entregue");
        }

        // Pagamento avulso: sinal depois de aberta ou o restante de quem ficou devendo
        public function pagamento($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $order = new Order();
            $current = $order->getOrder((int) $id, $_SESSION['id']);
            if(empty($current) || $current[0]['status'] == "cancelada"){
                $this->flash("error", "O.S não encontrada.");
            }

            $balance = Order::balance($current[0]);
            $lines = $this->paymentLines();
            $total = Payment::total($lines);

            if($total <= 0){
                $this->flash("error", "Informe o valor recebido.");
            }
            if($total > $balance + 0.001){
                $this->flash("error", "O valor (R$ ".number_format($total, 2, ",", ".").") passa do que falta receber (R$ ".number_format($balance, 2, ",", ".").").");
            }
            if(Payment::blockedByClosedCash($current[0]['branch_id'])){
                $this->flash("error", "Abra o caixa do dia antes de receber.");
            }

            $stage = $current[0]['status'] == "entregue" ? "posterior" : "sinal";
            (new Payment())->add("os", $id, $stage, $lines);
            $order->setPaymentTracked($id);
            Audit::log("os_pagamento", (int) $id, Payment::STAGES[$stage].": ".Payment::describe($lines));

            $this->flash("success", "Pagamento da O.S #".(int) $id." registrado: ".Payment::describe($lines).".");
        }

        public function estornarPagamento($paymentId = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            Access::require("estornar", "/servicos");

            $payment = new Payment();
            $row = $payment->get((int) $paymentId);
            $reason = trim(isset($_POST['reason']) ? (string) $_POST['reason'] : "");

            if(!$row || $row['source'] != "os" || $row['canceled_at']){
                $this->flash("error", "Pagamento não encontrado.");
            }
            if($reason === ""){
                $this->flash("error", "Informe o motivo do estorno.");
            }

            $payment->cancel($row['id'], $reason);
            Audit::log("os_estorno", (int) $row['source_id'], Payment::METHODS[$row['method']]." R$ ".number_format($row['amount'], 2, ",", ".")." · ".$reason);
            $this->flash("success", "Pagamento estornado na O.S #".(int) $row['source_id'].".");
        }

        private function paymentLines(){
            return Payment::parseLines(
                isset($_POST['pay_method']) ? (array) $_POST['pay_method'] : [],
                isset($_POST['pay_amount']) ? (array) $_POST['pay_amount'] : [],
                isset($_POST['pay_installments']) ? (array) $_POST['pay_installments'] : []
            );
        }

        // ---------- Garantia ----------

        // Situação da garantia de uma O.S entregue (modal "Retorno em garantia")
        public function garantia($id = ""){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin() || empty($id)){
                echo json_encode(["found" => false]);
                exit();
            }

            $order = new Order();
            $info = $order->warrantyInfo((int) $id, $_SESSION['id']);

            if(!$info || $info['status'] != "entregue"){
                echo json_encode(["found" => false]);
                exit();
            }

            echo json_encode(["found" => true, "order" => $info, "warranty_days" => (int) Setting::get("warranty_days")]);
        }

        // O.S do cliente que estão na garantia (aviso no cadastro de nova O.S)
        public function garantiasCliente($client = ""){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin() || empty($client)){
                echo json_encode([]);
                exit();
            }

            $order = new Order();
            echo json_encode($order->warrantiesByClient((int) $client, $_SESSION['id']));
        }

        // Registra o retorno: cria uma O.S nova ligada à original e abre para editar
        public function retornoGarantia($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $reason = isset($_POST['defect']) ? trim($_POST['defect']) : "";

            $order = new Order();
            $info = empty($id) ? false : $order->warrantyInfo((int) $id, $_SESSION['id']);

            if(!$info || $info['status'] != "entregue"){
                $this->flash("error", "Só é possível registrar retorno de uma O.S entregue.");
            }

            if($info['open_return']){
                $this->flash("error", "Já existe um retorno em aberto para esta O.S: O.S #".(int) $info['open_return'].".");
            }

            if($reason === ""){
                $this->flash("error", "Descreva o problema que o cliente relatou no retorno.");
            }

            $deadline = date("Y-m-d", strtotime("+".max(0, (int) Setting::get("deadline_days"))." days"));
            $newId = $order->createWarrantyReturn($info, mb_substr($reason, 0, 2000), $deadline);

            if(!$newId){
                $this->flash("error", "Não foi possível registrar o retorno. Tente novamente.");
            }

            Audit::log("os_garantia", $newId, "Retorno da O.S #".(int) $info['id'].($info['valid'] ? " (na garantia)" : " (garantia vencida)"));

            $whatsapp = new WhatsApp();
            $sent = $whatsapp->notifyOrder($newId, $_SESSION['id']);

            $_SESSION['message'] = [
                "status" => "success",
                "text" => $info['valid']
                    ? "Retorno em garantia registrado: O.S #".$newId." (sem cobrança enquanto estiver em análise). Confira o checklist e salve.".WhatsApp::feedback($sent)
                    : "Retorno fora da garantia registrado: O.S #".$newId.". Informe o valor do serviço e salve.".WhatsApp::feedback($sent)
            ];

            header("Location: /servicos/edit/".$newId);
            exit();
        }

        // Resultado da análise: garantia coberta (sem cobrança) ou negada (vira serviço pago)
        public function decisaoGarantia($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $result = isset($_POST['result']) ? $_POST['result'] : "";
            $reason = isset($_POST['reason']) ? $_POST['reason'] : "";
            $note = isset($_POST['note']) ? trim($_POST['note']) : "";

            if(!in_array($result, ["coberta", "negada"])){
                $this->flash("error", "Escolha se a garantia cobre ou não o retorno.");
            }

            if($result == "negada"){
                if(!isset(Order::WARRANTY_DENY_REASONS[$reason])){
                    $this->flash("error", "Escolha o motivo da garantia não cobrir.");
                }

                $note = Order::WARRANTY_DENY_REASONS[$reason].($note !== "" ? ": ".$note : "");
            }

            $order = new Order();

            if(!$order->setWarrantyResult((int) $id, $result, $note)){
                $this->flash("error", "Não foi possível salvar: a O.S não é um retorno em aberto.");
            }

            Audit::log("os_analise", (int) $id, $result == "coberta" ? "Garantia coberta" : "Garantia negada: ".$note);

            $this->flash("success", $result == "coberta"
                ? "Garantia coberta na O.S #".(int) $id.": o serviço sai sem cobrança."
                : "Garantia negada na O.S #".(int) $id." (".$note."). Informe o valor e envie o orçamento ao cliente.", $result == "negada" ? "/servicos/edit/".(int) $id : "/servicos");
        }

        private function flash($status, $text, $location = "/servicos"){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: ".$location);
            exit();
        }

        private function getStockForParts(){
            // Sem o módulo de estoque, a O.S só aceita peças "fora do estoque"
            if(!Module::has("estoque")){
                return [];
            }

            $stock = new Stock();
            $items = $stock->getStock("", $_SESSION['id']);

            return empty($items) ? [] : $items;
        }

        // Peças dos parceiros que liberaram o uso nas O.S
        private function getPartnerStockForParts(){
            try{
                return array_values((new Partnership())->usableItems($_SESSION['id']));
            }catch(Throwable $e){
                return [];
            }
        }

        // Peças enviadas pelo formulário: [stock_id => quantidade] ("parts" = meu estoque, "partner_parts" = de parceiros)
        private function getFormParts($field = "parts"){
            $parts = [];

            if(isset($_POST[$field]) && is_array($_POST[$field])){
                foreach($_POST[$field] as $stock_id => $quantity){
                    $stock_id = (int) $stock_id;
                    $quantity = (int) $quantity;

                    if($stock_id > 0 && $quantity > 0){
                        $parts[$stock_id] = min($quantity, 99);
                    }
                }
            }

            return $parts;
        }

        // Peças que não estão no estoque: [[description, cost, quantity], ...]
        private function getFormExtraParts(){
            $extra = [];

            if(isset($_POST['extra_parts']) && is_array($_POST['extra_parts'])){
                foreach($_POST['extra_parts'] as $part){
                    $description = isset($part['description']) ? trim($part['description']) : "";
                    $quantity = isset($part['quantity']) ? (int) $part['quantity'] : 1;

                    // "R$ 1.234,56" => 1234.56
                    $cost = isset($part['cost']) ? preg_replace("/\D/", "", $part['cost']) : "";
                    $cost = $cost === "" ? 0 : ((int) $cost) / 100;

                    if($description !== "" && $quantity > 0){
                        $extra[] = [
                            "description" => mb_substr($description, 0, 255),
                            "cost" => $cost,
                            "quantity" => min($quantity, 99)
                        ];
                    }
                }
            }

            return $extra;
        }

        // Prazo de entrega: data válida (AAAA-MM-DD) ou vazio
        private function getFormDeadline(){
            $deadline = isset($_POST['deadline']) ? trim($_POST['deadline']) : "";
            $date = DateTime::createFromFormat("Y-m-d", $deadline);

            return ($date && $date->format("Y-m-d") === $deadline) ? $deadline : null;
        }

        // Checklist de entrada: só itens e respostas conhecidos, salvo como JSON
        private function getFormChecklist(){
            $checklist = [];

            if(isset($_POST['checklist']) && is_array($_POST['checklist'])){
                // Aceita os itens atuais da loja e os que já estavam na O.S (se um item foi removido depois)
                $allowed = Setting::checklistItems();

                foreach($_POST['checklist'] as $item => $answer){
                    $item = preg_replace("/[^a-z0-9_]/", "", (string) $item);

                    if(($item !== "" && (isset($allowed[$item]) || isset(CHECKLIST_ITEMS[$item]) || preg_match("/^item_[a-z0-9_]{1,40}$/", $item))) && array_key_exists($answer, CHECKLIST_OPTIONS) && $answer !== ""){
                        $checklist[$item] = $answer;
                    }
                }
            }

            $notes = isset($_POST['checklist_notes']) ? trim($_POST['checklist_notes']) : "";
            if($notes !== ""){
                $checklist['_obs'] = mb_substr($notes, 0, 500);
            }

            return empty($checklist) ? null : json_encode($checklist, JSON_UNESCAPED_UNICODE);
        }

        // Lê e valida os campos do formulário de O.S (nova e edição)
        private function getFormData(){
            $required = [
                "client" => "Selecione o cliente.",
                "product" => "Selecione o modelo do aparelho.",
                "defect" => "Descreva o defeito relatado.",
                "service" => "Descreva o serviço a ser feito."
            ];

            foreach($required as $field => $message){
                if(!isset($_POST[$field]) || empty(trim($_POST[$field]))){
                    $_SESSION['message']['text'] = $message;
                    return false;
                }
            }

            // Cliente e modelo precisam ser da loja (ou do catálogo padrão)
            $client = new Client();
            if(empty($client->getClient((int) $_POST['client'], $_SESSION['id']))){
                $_SESSION['message']['text'] = "Cliente inválido.";
                return false;
            }

            if(!(new Product())->canUse((int) $_POST['product'])){
                $_SESSION['message']['text'] = "Modelo do aparelho inválido.";
                return false;
            }

            // "R$ 1.234,56" => 1234.56
            $price = isset($_POST['price']) ? preg_replace("/\D/", "", $_POST['price']) : "";
            $price = $price === "" ? 0 : ((int) $price) / 100;

            $lock = isset($_POST['device_password']) ? trim($_POST['device_password']) : "";

            // Padrão: mantém só números de 1 a 9, sem repetir (ex.: "padrao:1-5-9")
            if(strpos($lock, "padrao:") === 0){
                $dots = array_unique(array_filter(explode("-", substr($lock, 7)), function($n){
                    return ctype_digit($n) && $n >= 1 && $n <= 9;
                }));
                $lock = count($dots) >= 2 ? "padrao:".implode("-", $dots) : "";
            }

            // Os valores vão por bindValue (prepared statement), então não precisa de addslashes
            return [
                "client" => (int) $_POST['client'],
                "product" => (int) $_POST['product'],
                "imei" => isset($_POST['imei']) ? trim($_POST['imei']) : "",
                "device_password" => mb_substr($lock, 0, 30),
                "defect" => trim($_POST['defect']),
                "service" => trim($_POST['service']),
                "price" => $price,
                "notes" => isset($_POST['notes']) ? trim($_POST['notes']) : "",
                "deadline" => $this->getFormDeadline(),
                "checklist" => $this->getFormChecklist(),
                "technician" => $this->getFormTechnician()
            ];
        }

        // Técnico responsável: precisa ser alguém da equipe desta loja
        private function getFormTechnician(){
            $id = isset($_POST['technician']) ? (int) $_POST['technician'] : 0;

            if($id <= 0){
                return null;
            }

            foreach((new User())->members($_SESSION['id']) as $member){
                if((int) $member['id'] === $id){
                    return $id;
                }
            }

            return null;
        }

        // Equipe para o campo "Técnico responsável" (ativos + o atual, se foi desativado)
        private function teamForForm($current = null){
            $team = [];

            foreach((new User())->members($_SESSION['id']) as $member){
                if((int) $member['status'] === 1 || (int) $member['id'] === (int) $current){
                    $team[] = ["id" => (int) $member['id'], "name" => $member['name'], "role" => $member['store_id'] ? $member['role'] : "dono"];
                }
            }

            return $team;
        }
    }
?>
