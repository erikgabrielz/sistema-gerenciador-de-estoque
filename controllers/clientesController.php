<?php
    class clientesController extends Controller{

        public function index(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $data['title'] = "Clientes - ".APP_NAME;
            $this->loadView("clients/clients", $data);
        }

        public function getClients($id = ""){
            $return = [
                "status" => 204,
                "data" => "Nenhum Cliente cadastrado!"
            ];

            $user_id = "";

            if(isset($_SESSION['id']) && !empty($_SESSION['id'])){
                $user_id = $_SESSION['id'];
            }

            $client = new Client();
            $client = $client->getClient($id, $user_id);

            if(!empty($client)){
                $return = $client;
            }

            echo json_encode($return);
        }

        public function add(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $data['title'] = "Adicionar Cliente - ".APP_NAME;
            $this->loadView("clients/add", $data);
        }

        public function addCliente(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $data = $this->getFormData();

            if($data === false){
                header("Location: /clientes/add");
                exit();
            }

            $client = new Client();

            if($data['cpf'] !== "Não informado" && $client->findDuplicate("cpf", $data['cpf'])){
                $_SESSION['message'] = ["status" => "error", "text" => "Já existe um cliente com este CPF/CNPJ."];
                header("Location: /clientes/add");
                exit();
            }

            $id = $client->addClient($data);

            if(!$id){
                $_SESSION['message'] = ["status" => "error", "text" => "Não foi possível cadastrar. Tente novamente."];
                header("Location: /clientes/add");
                exit();
            }

            $_SESSION['message'] = ["status" => "success", "text" => "Cliente ".$data['name']." cadastrado!"];

            // "Salvar e abrir nova O.S"
            if(isset($_POST['next']) && $_POST['next'] == "order"){
                header("Location: /servicos/newOrder/".$id);
                exit();
            }

            header("Location: /clientes");
        }

        public function edit($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $client = new Client();
            $result = empty($id) ? false : $client->getClient((int) $id, $_SESSION['id']);

            if(empty($result)){
                $_SESSION['message'] = ["status" => "error", "text" => "Cliente não encontrado."];
                header("Location: /clientes");
                exit();
            }

            $data["client"] = $result;

            // Resumo para o topo da edição
            $order = new Order();
            $orders = $order->getByClient((int) $id);
            $data['orders_count'] = count($orders);
            $data['total_spent'] = array_sum(array_map(function($item){
                return in_array($item['status'], ORDER_FINISHED) ? $item['price'] : 0;
            }, $orders));

            $data['title'] = "Editar cliente - ".APP_NAME;
            $this->loadView("clients/edit", $data);
        }

        public function update($id = ""){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $client = new Client();
            $current = empty($id) ? false : $client->getClient((int) $id, $_SESSION['id']);

            if(empty($current)){
                header("Location: /clientes");
                exit();
            }

            $data = $this->getFormData();

            if($data === false){
                header("Location: /clientes/edit/".$id);
                exit();
            }

            // CPF só pode ser alterado enquanto ainda não foi informado
            $currentCpf = $current[0]['cpf'];
            if($currentCpf !== "" && $currentCpf !== "Não informado"){
                unset($data['cpf']);
            }elseif($data['cpf'] !== "Não informado" && $client->findDuplicate("cpf", $data['cpf'], $id)){
                $_SESSION['message'] = ["status" => "error", "text" => "Já existe um cliente com este CPF/CNPJ."];
                header("Location: /clientes/edit/".$id);
                exit();
            }

            if($client->save($data, (int) $id)){
                $_SESSION['message'] = ["status" => "success", "text" => "Cadastro de ".$data['name']." atualizado!"];
            }else{
                $_SESSION['message'] = ["status" => "error", "text" => "Operação não realizada. Tente novamente!"];
            }

            if(isset($_POST['next']) && $_POST['next'] == "order"){
                header("Location: /servicos/newOrder/".$id);
                exit();
            }

            header("Location: /clientes");
        }

        // Aviso de duplicado enquanto digita: /clientes/verificar?campo=phone&valor=...&id=5
        public function verificar(){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin()){
                echo json_encode(["found" => false]);
                exit();
            }

            $client = new Client();
            $match = $client->findDuplicate(
                isset($_GET['campo']) ? $_GET['campo'] : "",
                isset($_GET['valor']) ? $_GET['valor'] : "",
                isset($_GET['id']) ? (int) $_GET['id'] : 0
            );

            echo json_encode($match ? ["found" => true, "id" => (int) $match['id'], "name" => $match['name']] : ["found" => false]);
        }

        // Lê e valida o formulário de cliente (cadastro e edição)
        private function getFormData(){
            $value = function($field, $default = ""){
                $text = isset($_POST[$field]) ? trim(preg_replace("/\s+/", " ", $_POST[$field])) : "";
                return $text === "" ? $default : $text;
            };

            $name = $value("name");
            $phone = $value("phone");
            $cpf = $value("cpf");
            $email = $value("email");

            if($name === ""){
                $_SESSION['message'] = ["status" => "error", "text" => "Informe o nome do cliente."];
                return false;
            }

            if(strlen(preg_replace("/\D/", "", $phone)) < 10){
                $_SESSION['message'] = ["status" => "error", "text" => "Informe um telefone válido com DDD."];
                return false;
            }

            $cpfDigits = strlen(preg_replace("/\D/", "", $cpf));
            if($cpf !== "" && $cpfDigits != 11 && $cpfDigits != 14){
                $_SESSION['message'] = ["status" => "error", "text" => "CPF/CNPJ incompleto. Deixe em branco se o cliente não informou."];
                return false;
            }

            if($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)){
                $_SESSION['message'] = ["status" => "error", "text" => "E-mail inválido."];
                return false;
            }

            // Mesmos valores padrão usados desde a primeira versão do cadastro
            return [
                "name" => mb_substr($name, 0, 150),
                "phone" => mb_substr($phone, 0, 15),
                "cpf" => $cpf !== "" ? $cpf : "Não informado",
                "email" => $email !== "" ? mb_substr($email, 0, 150) : "Não consta",
                "cep" => $value("cep", "Não consta"),
                "street" => mb_substr($value("street", "Não consta"), 0, 50),
                "number" => mb_substr($value("number", "s/nº"), 0, 6),
                "complement" => mb_substr($value("complement"), 0, 50),
                "district" => mb_substr($value("district", "Não consta"), 0, 50),
                "uf" => mb_substr($value("uf", "PR"), 0, 2),
                "city" => mb_substr($value("city", "Virmond"), 0, 50),
                "notes" => mb_substr($value("notes"), 0, 1000)
            ];
        }

        public function delete($id){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            Access::require("clientes_apagar", "/clientes");

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(!empty($id)){
                $order = new Order();

                if($order->countByClient($id) > 0){
                    $_SESSION['message']['text'] = "Este cliente possui ordens de serviço e não pode ser excluído.";
                    header("Location: /clientes");
                    exit();
                }

                $client = new Client();
                $old = $client->getClient((int) $id, $_SESSION['id']);
                $return = $client->delete($id);

                if($return){
                    Audit::log("cliente_apagado", (int) $id, !empty($old) ? $old[0]['name'] : "");
                    $_SESSION['message'] = [
                        "status" => "success",
                        "text" => "Operação realizada com sucesso!"
                    ];
                }
            }

            header("Location: /clientes");
        }

        public function verifyCPF($cpf){
            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $client = new Client();
            $result = $client->consultCPF($cpf);

            $response = [
                "status" => 200,
                "body" => false
            ];

            if($result){
                $response = [
                    "status" => 200,
                    "body" => true
                ];
            }
        
            echo json_encode($response);
        }
    
        // Dados completos do cliente + histórico de O.S (modal da lista de clientes)
        public function detalhes($id = ""){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin() || empty($id)){
                echo json_encode(["found" => false]);
                exit();
            }

            $client = new Client();
            $result = $client->getClient((int) $id, $_SESSION['id']);

            if(empty($result)){
                echo json_encode(["found" => false]);
                exit();
            }

            $order = new Order();
            $orders = $order->getByClient((int) $id);

            $spent = 0;
            foreach($orders as $item){
                if(in_array($item['status'], ORDER_FINISHED)){
                    $spent += $item['price'];
                }
            }

            echo json_encode([
                "found" => true,
                "client" => $result[0],
                "orders" => $orders,
                "total_spent" => $spent,
                "status_labels" => ORDER_STATUS
            ]);
        }

        // Cadastro rápido pelo modal da O.S (responde JSON em vez de redirecionar)
        public function addClienteAjax(){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin()){
                echo json_encode(["ok" => false, "message" => "Sessão expirada. Faça login novamente."]);
                exit();
            }

            $name = isset($_POST['name']) ? trim($_POST['name']) : "";
            $cpf = isset($_POST['cpf']) ? trim($_POST['cpf']) : "";
            $phone = isset($_POST['phone']) ? trim($_POST['phone']) : "";

            if($name === "" || $phone === ""){
                echo json_encode(["ok" => false, "message" => "Preencha nome e telefone."]);
                exit();
            }

            $client = new Client();

            if($cpf !== "" && $client->consultCPF($cpf)){
                echo json_encode(["ok" => false, "field" => "cpf", "message" => "Este CPF/CNPJ já está cadastrado."]);
                exit();
            }

            $email = isset($_POST['email']) ? trim($_POST['email']) : "";

            $data = [
                "name" => $name,
                "cpf" => $cpf !== "" ? $cpf : "Não informado",
                "phone" => $phone,
                "uf" => "PR",
                "city" => "Virmond",
                "email" => $email !== "" ? $email : "Não consta",
                "cep" => "Não Consta",
                "street" => "Não Consta",
                "number" => "s/nº",
                "district" => "Não consta"
            ];

            $id = $client->addClient($data);

            echo json_encode($id
                ? ["ok" => true, "id" => (int) $id, "label" => $cpf !== "" ? $name." - ".$cpf : $name]
                : ["ok" => false, "message" => "Não foi possível cadastrar. Tente novamente."]
            );
        }
    }
?>
