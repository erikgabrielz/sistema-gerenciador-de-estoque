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

            for($i = 0; $i < count(TABLES); $i ++){
                $table = TABLES[$i];
                $model = new $table();
                $usage = $model->usageMap($_SESSION['id']);

                $data['tables'][$table] = [
                    "label" => TABLES_PT[$i],
                    "max" => self::MAX_LENGTH[$table],
                    "items" => array_map(function($row) use ($usage){
                        return [
                            "id" => (int) $row['id'],
                            "value" => $row['value'],
                            "used" => isset($usage[$row['id']]) ? $usage[$row['id']] : 0,
                            "global" => $row['owner'] === null,
                            "hidden" => (bool) $row['hidden']
                        ];
                    }, $model->forStore())
                ];
            }

            $data['isAdmin'] = Catalog::isAdmin();
            $this->loadView("database/management", $data);
        }

        // Telas antigas (formulário por página): tudo agora é feito na tela de cadastros
        public function add(){ header("Location: /database"); exit(); }
        public function edit(){ header("Location: /database"); exit(); }
        public function update(){ header("Location: /database"); exit(); }
        public function delete(){ header("Location: /database"); exit(); }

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

            // Já existe no catálogo ou na loja (ignora maiúsculas, acentos e espaços): usa o existente
            $product = new Product();
            $similar = $product->findSimilar($value);

            if($similar){
                $product->setHidden($similar['id'], false);
                echo json_encode(["ok" => true, "id" => (int) $similar['id'], "label" => $similar['value'], "existing" => true]);
                exit();
            }

            $id = $product->add(mb_substr($value, 0, self::MAX_LENGTH["Product"]));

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

            // Renomear é para dono/gerente; cadastrar novo item é liberado para todos
            if($id > 0 && !Access::can("cadastros")){
                echo json_encode(["ok" => false, "message" => "Seu perfil não pode renomear cadastros. Fale com o dono ou gerente."]);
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
            $global = Catalog::isAdmin() && !empty($_POST['global']);

            // Renomear: a loja só os itens dela (o catálogo padrão é do administrador)
            if($id > 0 && !$model->ownsOrAdmin($id)){
                echo json_encode(["ok" => false, "message" => "Itens do catálogo padrão não podem ser alterados. Use \"Sugerir correção\"."]);
                exit();
            }

            // Não deixa duplicar (ignora maiúsculas, acentos e espaços). Ao adicionar, devolve o existente.
            $similar = $model->findSimilar($value, $id);

            if($similar){
                if($id > 0){
                    echo json_encode(["ok" => false, "message" => "\"".$similar['value']."\" já está cadastrado."]);
                    exit();
                }

                $model->setHidden($similar['id'], false);
                echo json_encode([
                    "ok" => true, "existing" => true, "id" => (int) $similar['id'], "value" => $similar['value'],
                    "global" => $similar['owner'] === null,
                    "message" => "\"".$similar['value']."\" já existe".($similar['owner'] === null ? " no catálogo padrão" : "")." e foi selecionado."
                ]);
                exit();
            }

            if($id > 0){
                $ok = $model->update($value, $id);
            }else{
                $id = (int) $model->add($value, $global);
                $ok = $id > 0;
            }

            echo json_encode($ok
                ? ["ok" => true, "id" => $id, "value" => $value, "global" => $global]
                : ["ok" => false, "message" => "Não foi possível salvar. Tente novamente."]
            );
        }

        public function apagarAjax(){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin()){
                echo json_encode(["ok" => false, "message" => "Sessão expirada. Faça login novamente."]);
                exit();
            }

            Access::require("cadastros", "/database");

            $table = isset($_POST['table']) ? $_POST['table'] : "";
            $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

            if(!in_array($table, TABLES) || $id <= 0){
                echo json_encode(["ok" => false, "message" => "Registro inválido."]);
                exit();
            }

            $model = new $table();

            if($model->isGlobal($id)){
                echo json_encode(["ok" => false, "message" => "Itens do catálogo padrão não podem ser apagados. Você pode ocultá-los."]);
                exit();
            }

            $inUse = $model->usage($id);
            if($inUse > 0){
                echo json_encode(["ok" => false, "message" => "Está em uso em ".$inUse." registro(s). Renomeie em vez de apagar."]);
                exit();
            }

            echo json_encode($model->delete($id)
                ? ["ok" => true]
                : ["ok" => false, "message" => "Não foi possível apagar."]
            );
        }

        // Oculta ou mostra um item do catálogo padrão só para esta loja
        public function ocultarAjax(){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin()){
                echo json_encode(["ok" => false, "message" => "Sessão expirada. Faça login novamente."]);
                exit();
            }

            Access::require("cadastros", "/database");

            $table = isset($_POST['table']) ? $_POST['table'] : "";
            $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

            if(!in_array($table, TABLES) || $id <= 0){
                echo json_encode(["ok" => false, "message" => "Registro inválido."]);
                exit();
            }

            $model = new $table();
            $hidden = !empty($_POST['hidden']);

            echo json_encode($model->setHidden($id, $hidden) ? ["ok" => true, "hidden" => $hidden] : ["ok" => false, "message" => "Só itens do catálogo padrão podem ser ocultados."]);
        }

        // A loja sugere uma correção num item do catálogo padrão (o administrador aprova)
        public function sugerirAjax(){
            header("Content-Type: application/json; charset=utf-8");

            if(!$this->validLogin()){
                echo json_encode(["ok" => false, "message" => "Sessão expirada. Faça login novamente."]);
                exit();
            }

            $table = isset($_POST['table']) ? $_POST['table'] : "";
            $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
            $value = isset($_POST['value']) ? trim(preg_replace("/\s+/", " ", $_POST['value'])) : "";

            if(!in_array($table, TABLES) || $id <= 0 || $value === ""){
                echo json_encode(["ok" => false, "message" => "Escreva a correção."]);
                exit();
            }

            $model = new $table();
            echo json_encode($model->suggest($id, $value) ? ["ok" => true] : ["ok" => false, "message" => "Não foi possível enviar a sugestão."]);
        }
    }
