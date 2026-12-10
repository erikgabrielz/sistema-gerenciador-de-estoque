<?php
    class servicosController extends Controller{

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

            $data['current'] = ["client" => $client_id];
            $data['parts'] = [];
            $data['stock'] = $this->getStockForParts();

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

            $order = new Order();
            $order_id = $order->add($data);

            if($order_id){
                $orderPart = new OrderPart();
                $orderPart->replace($order_id, $this->getFormParts(), $this->getFormExtraParts());

                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Ordem de serviço #".$order_id." cadastrada com sucesso!"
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

            if($data['order'][0]['status'] == "concluida"){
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
            $data['models'] = $product->getProduct();

            $orderPart = new OrderPart();
            $data['parts'] = $orderPart->getByOrder($id);
            $data['stock'] = $this->getStockForParts();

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

            if(empty($current) || $current[0]['status'] == "concluida"){
                $_SESSION['message']['text'] = "Esta O.S não pode ser editada.";
                header("Location: /servicos");
                exit();
            }

            if($order->save($data, $id)){
                $orderPart = new OrderPart();
                $orderPart->replace($id, $this->getFormParts(), $this->getFormExtraParts());

                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Operação realizada com sucesso!"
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

            // Uma O.S concluída já gerou venda no financeiro, então não muda mais de status
            if($current[0]['status'] == "concluida"){
                $_SESSION['message']['text'] = "Esta ordem de serviço já foi concluída.";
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

                // Ao concluir, só as peças do estoque usadas entram como venda
                // (uma venda por unidade, pelo valor unitário do estoque, igual à venda pela tela de Estoque).
                // O valor do serviço aparece nos cartões de serviços do financeiro.
                if($status == "concluida"){
                    $sale = new Sale();

                    foreach($orderPart->getByOrder($id) as $part){
                        // Peça fora do estoque não conta como venda
                        if($part['stock_id'] == 0){
                            continue;
                        }

                        for($i = 0; $i < $part['quantity']; $i++){
                            $sale->add($part['cost']);
                        }
                    }
                }

                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "O.S #".$id." marcada como \"".ORDER_STATUS[$status]."\"."
                ];
            }

            header("Location: /servicos");
        }

        public function delete($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(!empty($id)){
                $order = new Order();

                if($order->delete($id)){
                    $_SESSION['message'] = [
                        "status" => "success",
                        "text" => "Operação realizada com sucesso!"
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
            $data['title'] = "O.S #".$id." - ".APP_NAME;
            $this->loadView("orders/print_order", $data);
        }

        // Itens do estoque para o seletor de peças
        private function getStockForParts(){
            $stock = new Stock();
            $items = $stock->getStock("", $_SESSION['id']);

            return empty($items) ? [] : $items;
        }

        // Peças enviadas pelo formulário: [stock_id => quantidade]
        private function getFormParts(){
            $parts = [];

            if(isset($_POST['parts']) && is_array($_POST['parts'])){
                foreach($_POST['parts'] as $stock_id => $quantity){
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
                "notes" => isset($_POST['notes']) ? trim($_POST['notes']) : ""
            ];
        }
    }
?>
