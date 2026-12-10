<?php
    class homeController extends Controller{
        public function index(){
            
            if(strpos($_SERVER["REQUEST_URI"], "?i=1")){
                header("Location: /");
                exit();
            }

            // Estoque é dado da loja: sem login, vai para a tela de entrar
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            $data['title'] = "Home - ".APP_NAME;         
            $this->loadView("home/home", $data);
        }

        public function getStock(){
            $return = [
                "status" => 204,
                "data" => "Nenhum produto encontrado!"
            ];

            if(!$this->validLogin()){
                echo json_encode($return);
                exit();
            }

            $stock = new Stock();
            $stock = $stock->getStock("", $_SESSION['id']);

            if(!empty($stock)){
                $return = $stock;
            }

            echo json_encode($return);
        }

        public function add(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $data['title'] = "Adicionar produto - ".APP_NAME;
            $data['items'] = $this->formItems();

            $this->loadView("home/addProduct", $data);
        }

        public function addProduct(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            $data = [];

            $keys = array_keys($_POST);
            $lowerKeys = array_map(function($key) {
                return lcfirst($key);
            }, $keys);

            $_POST = array_combine($lowerKeys, $_POST);

            for($i = 0; $i < count(STOCK_COLUMNS); $i++){
                if(isset($_POST[STOCK_COLUMNS[$i]]) && !empty($_POST[STOCK_COLUMNS[$i]])){
                    $data[STOCK_COLUMNS[$i]] = addslashes($_POST[STOCK_COLUMNS[$i]]);
                }

                if($_POST[STOCK_COLUMNS[$i]] == 0){
                    $data[STOCK_COLUMNS[$i]] = 1;
                }
            }

            if(!$this->catalogAllowed($data)){
                header("Location: /home/add");
                exit();
            }

            $stock = new Stock();
            $return = $stock->add($data);

            if($return){
                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Item adicionado ao estoque!"
                ];
            }

            // "Salvar e adicionar outro" volta para o formulário
            if($return && isset($_POST['next']) && $_POST['next'] == "another"){
                header("Location: /home/add");
                exit();
            }

            header("Location: /");
        }

        public function edit($id = ""){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $data['title'] = "Editar item - ".APP_NAME;

            $stock = new Stock();
            $data["item"] = $stock->getStock($id, $_SESSION['id']);
            $data["raw"] = $stock->getRawById($id);

            if(empty($data["item"]) || empty($data["raw"])){
                header("Location: /");
                exit();
            }

            $data['items'] = $this->formItems($data["raw"]);

            $this->loadView("home/editProduct", $data);
        }

        public function update(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            $data = [];
            $data["id"] = addslashes($_POST['id']);

            $keys = array_keys($_POST);
            $lowerKeys = array_map(function($key) {
                return lcfirst($key);
            }, $keys);

            $_POST = array_combine($lowerKeys, $_POST);

            for($i = 0; $i < count(STOCK_COLUMNS); $i++){ 
                if(isset($_POST[STOCK_COLUMNS[$i]]) && !empty($_POST[STOCK_COLUMNS[$i]])){
                    $data[STOCK_COLUMNS[$i]] = addslashes($_POST[STOCK_COLUMNS[$i]]);
                }

                if($_POST[STOCK_COLUMNS[$i]] == 0){
                    $data[STOCK_COLUMNS[$i]] = 1;
                }
            }

            if(!$this->catalogAllowed($data)){
                header("Location: /");
                exit();
            }

            $stock = new Stock();
            $return = $stock->save($data);

            if($return){
                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Operação realizada com sucesso!"
                ];
            }

            header("Location: /");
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
                $stock = new Stock();
                $return = $stock->delete($id);

                if($return){
                    $_SESSION['message'] = [
                        "status" => "success",
                        "text" => "Operação realizada com sucesso!"
                    ];
                }
            }

            header("Location: /");
        }

        public function sell($id = ""){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            if(empty($id)){
                header("Location: /");
                exit();
            }

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Venda não realizada: o item está sem estoque."
            ];

            $stock = new Stock();
            $return = $stock->sell($id);

            if($return){
                $_SESSION['message'] = [
                    "status" => "success",
                    "text" => "Operação realizada com sucesso!"
                ];
            }

            header("Location: /");
        }

        // Listas do formulário: catálogo + itens da loja. Na edição, inclui o valor atual
        // mesmo se a loja ocultou ou o administrador desativou (para não perder a seleção).
        private function formItems($raw = null){
            $items = [];

            for($i = 0; $i < count(TABLES); $i++){
                $table = TABLES[$i];
                $model = new $table();
                $function = "get".$table;
                $rows = $model->$function();
                $rows = $rows ? $rows : [];

                $column = strtolower($table);
                if($raw && !empty($raw[$column]) && !in_array((int) $raw[$column], array_map("intval", array_column($rows, "id")))){
                    $current = $model->find($raw[$column]);
                    if($current) $rows[] = $current;
                }

                $items[$table] = $rows;
            }

            return $items;
        }

        // Só aceita itens do catálogo padrão ou da própria loja
        private function catalogAllowed($data){
            for($i = 0; $i < count(TABLES); $i++){
                $column = strtolower(TABLES[$i]);
                $table = TABLES[$i];

                if(isset($data[$column]) && !(new $table())->canUse($data[$column])){
                    $_SESSION['message'] = ["status" => "error", "text" => "Um dos valores escolhidos não está disponível para a sua loja."];
                    return false;
                }
            }

            return true;
        }
    }
