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

            Module::require("estoque");

            $data['title'] = "Home - ".APP_NAME;         
            $this->loadView("home/home", $data);
        }

        public function getStock(){
            header("Content-Type: application/json; charset=utf-8");
            // Nunca guardar em cache (o navegador podia reaproveitar uma resposta antiga em HTML)
            header("Cache-Control: no-store, private");

            $return = [
                "status" => 204,
                "data" => "Nenhum produto encontrado!"
            ];

            if(!$this->validLogin()){
                echo json_encode($return, JSON_INVALID_UTF8_SUBSTITUTE);
                exit();
            }

            Module::require("estoque");

            try{
                $stock = new Stock();
                $stock = $stock->getStock("", $_SESSION['id']) ?: [];
            }catch(Throwable $e){
                // Mostra o motivo na tela em vez de uma resposta vazia
                error_log("Estoque: ".$e->getMessage());
                http_response_code(500);
                echo json_encode(["message" => "Erro ao ler o estoque: ".$e->getMessage()]);
                exit();
            }

            // Estoque que outras empresas liberaram para esta loja aparece junto (marcado como parceiro).
            // Se der problema aqui, o estoque da própria loja continua aparecendo.
            $partners = [];
            try{
                $partners = (new Partnership())->partnerItems($_SESSION['id']);
            }catch(Throwable $e){
                error_log("Estoque dos parceiros: ".$e->getMessage());
            }

            if(!empty($stock) || !empty($partners)){
                $return = array_merge($stock, $partners);
            }

            echo json_encode($return, JSON_INVALID_UTF8_SUBSTITUTE);
        }

        public function getPartnerStock(){
            header("Content-Type: application/json; charset=utf-8");
            header("Cache-Control: no-store, private");

            if(!$this->validLogin()){
                http_response_code(401);
                echo json_encode(["message" => "Sua sessão expirou. Entre novamente."]);
                exit();
            }

            Module::require("estoque");

            $model = new Partnership();
            $partners = [];
            foreach($model->received((int) $_SESSION['id']) as $partnership){
                $items = array_map(function($item){
                    return [
                        "category" => $item['category'],
                        "product" => $item['product'],
                        "brand" => $item['brand'],
                        "type" => $item['type'],
                        "extra" => $item['extra'],
                        "quantity" => $item['quantity'],
                        "sale_price" => $item['sale_price'],
                        "branch_name" => $item['branch_name']
                    ];
                }, $model->stock($partnership));

                $partners[] = [
                    "store_name" => $partnership['store_name'] ?: "Empresa #".$partnership['owner_store'],
                    "note" => $partnership['note'],
                    "items" => $items
                ];
            }

            echo json_encode(["partners" => $partners]);
        }

        public function add(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            Module::require("estoque");

            Access::require("estoque_editar", "/");

            $data['title'] = "Adicionar produto - ".APP_NAME;
            $data['items'] = $this->formItems();

            $this->loadView("home/addProduct", $data);
        }

        public function addProduct(){

            if(!$this->validLogin()){
                header("Location: /login");
                exit(); 
            }

            Module::require("estoque");

            Access::require("estoque_editar", "/");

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

            if($return && is_numeric($return)){
                $this->saveExtra((int) $return);
                $initial = (new Stock())->quantityOf((int) $return);
                if($initial > 0){
                    StockMovement::log((int) $return, "cadastro", $initial, "", "", (float) ((new Stock())->getStock((int) $return, $_SESSION['id'])[0]['price'] ?? 0));
                }
            }

            if($return){
                Audit::log("estoque_criado", is_numeric($return) ? (int) $return : null, $this->stockLabel(is_numeric($return) ? (int) $return : 0, $data));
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

            Module::require("estoque");

            Access::require("estoque_editar", "/");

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

            Module::require("estoque");

            Access::require("estoque_editar", "/");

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
            $stockId = isset($data['id']) ? (int) $data['id'] : 0;
            $before = $this->stockLabel($stockId);
            $qtyBefore = $stock->quantityOf($stockId);
            $return = $stock->save($data);

            if($return){
                $this->saveExtra($stockId);
                $qtyAfter = $stock->quantityOf($stockId);
                if($qtyBefore !== null && $qtyAfter !== null && $qtyAfter !== $qtyBefore){
                    StockMovement::log($stockId, "ajuste", $qtyAfter - $qtyBefore, "", "Editado na tela do estoque");
                }
                $after = $this->stockLabel($stockId);
                Audit::log("estoque_editado", $stockId ?: null, $before === $after ? $after : $before." → ".$after);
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

            Module::require("estoque");

            Access::require("estoque_editar", "/");

            $_SESSION['message'] = [
                "status" => "error",
                "text" => "Operação não realizada. Tente novamente!"
            ];

            if(!empty($id)){
                $stock = new Stock();
                $label = $this->stockLabel((int) $id);
                $return = $stock->delete($id);

                if($return){
                    Audit::log("estoque_apagado", (int) $id, $label);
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

            Module::require("estoque");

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
                StockMovement::log((int) $id, "venda", -1, "Botão vender");
                Audit::log("estoque_venda", (int) $id, $this->stockLabel((int) $id));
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

        // "Película iPhone 11 (qtd 3, R$ 25,00)" para o registro de atividades
        private function stockLabel($id, $fallback = []){
            $item = $id ? (new Stock())->getStock($id, $_SESSION['id']) : false;
            $item = !empty($item) ? $item[0] : null;

            if(!$item){
                return isset($fallback['quantity']) ? "qtd ".(int) $fallback['quantity'] : "";
            }

            return trim($item['category']." ".$item['product']." ".$item['brand'])." (qtd ".(int) $item['quantity'].", R$ ".number_format((float) $item['price'], 2, ",", ".").")";
        }

        // Preço de venda / mínimo vindos do formulário
        private function saveExtra($id){
            $sale = isset($_POST['sale_price']) ? preg_replace("/\D/", "", $_POST['sale_price']) : "";
            $min = isset($_POST['min_quantity']) && trim($_POST['min_quantity']) !== "" ? max(0, min(1000, (int) $_POST['min_quantity'])) : null;
            (new Stock())->setExtra($id, $sale === "" || (int) $sale === 0 ? null : ((int) $sale) / 100, $min);
        }

        // Histórico do item (modal)
        public function movimentos($id = ""){
            header("Content-Type: application/json; charset=utf-8");
            if(!$this->validLogin()){
                echo json_encode(["found" => false]);
                exit();
            }
            Module::require("estoque");

            $item = (new Stock())->getStock((int) $id, $_SESSION['id']);
            if(empty($item)){
                echo json_encode(["found" => false]);
                exit();
            }

            echo json_encode([
                "found" => true,
                "item" => ["name" => trim($item[0]['category']." ".$item[0]['product']." ".$item[0]['brand']), "quantity" => (int) $item[0]['quantity']],
                "movements" => (new StockMovement())->byItem((int) $id),
                "types" => StockMovement::TYPES
            ]);
        }
    }
?>
