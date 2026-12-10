<?php

    class databaseController extends Controller{

        // Tamanho máximo de cada valor (igual ao tamanho da coluna no banco)
        const MAX_LENGTH = ["Brand" => 30, "Category" => 30, "Extra" => 100, "Product" => 50, "Type" => 30, "Supplier" => 50];
        public function index(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $data['title'] = "Cadastros auxiliares - ".APP_NAME;

            $stock = new Stock();
            $order = new Order();
            $orderUsage = $order->productUsageCounts();

            for($i = 0; $i < count(TABLES); $i ++){
                $table = TABLES[$i];
                $column = strtolower($table);
                $model = new $table();
                $functionName = "get".$table;
                $rows = $model->$functionName();
                $usage = $stock->usageCounts($column);

                $data['tables'][$table] = [
                    "label" => TABLES_PT[$i],
                    "max" => self::MAX_LENGTH[$table],
                    "items" => array_map(function($row) use ($column, $usage, $orderUsage, $table){
                        $used = isset($usage[$row['id']]) ? (int) $usage[$row['id']] : 0;
                        if($table == "Product" && isset($orderUsage[$row['id']])){
                            $used += (int) $orderUsage[$row['id']];
                        }

                        return ["id" => (int) $row['id'], "value" => $row[$column], "used" => $used];
                    }, empty($rows) ? [] : $rows)
                ];
            }

            $this->loadView("database/management", $data);
        }

        public function add(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            $return = false;

            if(isset($_POST["table"]) && in_array($_POST["table"], TABLES) && isset($_POST["value"]) && !empty(trim($_POST["value"]))){
                $table = $_POST["table"];
                $value = trim($_POST["value"]);

                $table = new $table();
                $return = $table->add($value);
            }else{
                $_SESSION['message']['text'] = "Selecione a tabela e preencha o valor.";
                header("Location: /database");
                exit();
            }

            if($return){
                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Operação realizada com sucesso!"
                ];
            }
            header("Location: /database");
        }

        public function edit($table = "", $id = ""){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            if(!in_array($table, TABLES) || empty($id)){
                header("Location: /database");
                exit();
            }

            $model = new $table();
            $functionName = "get".$table;
            $item = $model->$functionName($id);

            if(empty($item)){
                $_SESSION['message'] = [
                    "status" => "error",
                    "text" => "Registro não encontrado."
                ];
                header("Location: /database");
                exit();
            }

            $index = array_search($table, TABLES);

            $data['title'] = "Editar ".TABLES_PT[$index]." - ".APP_NAME;
            $data['table'] = $table;
            $data['tableName'] = TABLES_PT[$index];
            $data['item'] = $item[0];
            $data['value'] = $item[0][strtolower($table)];
            $data['inUse'] = $this->countUsage($table, $id);

            $this->loadView("database/edit", $data);
        }

        public function update($table = "", $id = ""){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(!in_array($table, TABLES) || empty($id) || !isset($_POST['value']) || empty(trim($_POST['value']))){
                header("Location: /database");
                exit();
            }

            $model = new $table();

            if($model->update(trim($_POST['value']), $id)){
                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Operação realizada com sucesso!"
                ];
            }

            header("Location: /database");
        }

        public function delete($table = "", $id = ""){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(!in_array($table, TABLES) || empty($id)){
                header("Location: /database");
                exit();
            }

            // Se o valor estiver em uso, apagar faria os itens sumirem do estoque (INNER JOIN)
            $inUse = $this->countUsage($table, $id);

            if($inUse > 0){
                $_SESSION['message']['text'] = "Não é possível apagar: este valor está em uso em ".$inUse." registro(s) do estoque/ordens de serviço. Edite o valor em vez de apagar.";
                header("Location: /database");
                exit();
            }

            $model = new $table();

            if($model->delete($id)){
                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Operação realizada com sucesso!"
                ];
            }

            header("Location: /database");
        }

        private function countUsage($table, $id){
            $stock = new Stock();
            $total = $stock->countBy(strtolower($table), $id);

            // Modelos de celular também são usados nas ordens de serviço
            if($table == "Product"){
                $order = new Order();
                $total += $order->countByProduct($id);
            }

            return $total;
        }

    
        // Cadastro rápido de modelo de celular pelo modal da O.S (responde JSON)
        public function addModeloAjax(){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin()){
                echo json_encode(["ok" => false, "message" => "Sessão expirada. Faça login novamente."]);
                exit();
            }

            $value = isset($_POST['value']) ? trim($_POST['value']) : "";

            if(mb_strlen($value) < 2){
                echo json_encode(["ok" => false, "message" => "Digite o modelo do celular."]);
                exit();
            }

            // Evita cadastrar o mesmo modelo duas vezes
            $product = new Product();
            foreach((array) $product->getProduct() as $item){
                if(is_array($item) && mb_strtolower(trim($item['product'])) === mb_strtolower($value)){
                    echo json_encode(["ok" => true, "id" => (int) $item['id'], "label" => $item['product'], "existing" => true]);
                    exit();
                }
            }

            $id = $product->add($value);

            echo json_encode($id
                ? ["ok" => true, "id" => (int) $id, "label" => $value]
                : ["ok" => false, "message" => "Não foi possível cadastrar. Tente novamente."]
            );
        }
    
        // ---------- Tela nova (sem recarregar a página) ----------

        // Adiciona (sem id) ou renomeia (com id) um valor
        public function salvarAjax(){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin()){
                echo json_encode(["ok" => false, "message" => "Sessão expirada. Faça login novamente."]);
                exit();
            }

            $table = isset($_POST['table']) ? $_POST['table'] : "";
            $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
            $value = isset($_POST['value']) ? trim(preg_replace("/\s+/", " ", $_POST['value'])) : "";

            if(!in_array($table, TABLES)){
                echo json_encode(["ok" => false, "message" => "Tabela inválida."]);
                exit();
            }

            if($value === ""){
                echo json_encode(["ok" => false, "message" => "Digite um valor."]);
                exit();
            }

            if(mb_strlen($value) > self::MAX_LENGTH[$table]){
                echo json_encode(["ok" => false, "message" => "Máximo de ".self::MAX_LENGTH[$table]." caracteres."]);
                exit();
            }

            $model = new $table();
            $functionName = "get".$table;
            $column = strtolower($table);

            // Não deixa duplicar (ignora maiúsculas/minúsculas e espaços)
            foreach((array) $model->$functionName() as $row){
                if(is_array($row) && (int) $row['id'] !== $id && mb_strtolower(trim($row[$column])) === mb_strtolower($value)){
                    echo json_encode(["ok" => false, "message" => "\"".$row[$column]."\" já está cadastrado."]);
                    exit();
                }
            }

            if($id > 0){
                $ok = $model->update($value, $id);
            }else{
                $id = (int) $model->add($value);
                $ok = $id > 0;
            }

            echo json_encode($ok
                ? ["ok" => true, "id" => $id, "value" => $value]
                : ["ok" => false, "message" => "Não foi possível salvar. Tente novamente."]
            );
        }

        public function apagarAjax(){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin()){
                echo json_encode(["ok" => false, "message" => "Sessão expirada. Faça login novamente."]);
                exit();
            }

            $table = isset($_POST['table']) ? $_POST['table'] : "";
            $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

            if(!in_array($table, TABLES) || $id <= 0){
                echo json_encode(["ok" => false, "message" => "Registro inválido."]);
                exit();
            }

            $inUse = $this->countUsage($table, $id);
            if($inUse > 0){
                echo json_encode(["ok" => false, "message" => "Está em uso em ".$inUse." registro(s). Renomeie em vez de apagar."]);
                exit();
            }

            $model = new $table();
            echo json_encode($model->delete($id)
                ? ["ok" => true]
                : ["ok" => false, "message" => "Não foi possível apagar."]
            );
        }
    }
