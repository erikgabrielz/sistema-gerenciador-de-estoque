<?php

    class databaseController extends Controller{
        public function index(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $data['title'] = "Gerenciar banco de dados - ".APP_NAME;   

            for($i = 0; $i < count(TABLES); $i ++){
                // Instancia a classe dinamicamente
                $className = TABLES[$i];
                $instances[$i] = new $className();
                // Constrói o nome do método dinamicamente
                $functionName = "get" . TABLES[$i];
                // Chama o método na instância
                $result = $instances[$i]->$functionName();
                // Opcional: Armazene o resultado se necessário
                $data["items"][TABLES[$i]] = $result;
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

    }
