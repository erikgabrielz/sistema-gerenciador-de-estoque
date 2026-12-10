<?php
    // Administração do catálogo padrão (só o administrador do sistema, nível 1)
    // /catalogo/{Tabela}  — Brand, Category, Extra, Product, Type, Supplier
    class catalogoController extends Controller{

        private function guard(){
            if(!$this->validLogin()){
                header("Location: /login");
                exit();
            }

            if(!Catalog::isAdmin()){
                $_SESSION['message'] = ["status" => "error", "text" => "Somente o administrador do sistema gerencia o catálogo padrão."];
                header("Location: /database");
                exit();
            }
        }

        private function table($table){
            return in_array($table, TABLES) ? $table : TABLES[0];
        }

        private function back($table, $status, $text){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: /catalogo/index/".$table);
            exit();
        }

        public function index($table = ""){
            $this->guard();

            $table = $this->table($table);
            $model = new $table();

            $data['table'] = $table;
            $data['label'] = TABLES_PT[array_search($table, TABLES)];
            $data['globals'] = $model->adminGlobal();
            $data['groups'] = $model->adminStoreGroups();
            $data['suggestions'] = Catalog::pendingSuggestions($model->connection());
            $data['title'] = "Catálogo padrão - ".APP_NAME;

            $this->loadView("catalog/admin", $data);
        }

        // Adiciona direto no catálogo padrão
        public function adicionar($table = ""){
            $this->guard();
            $table = $this->table($table);
            $model = new $table();
            $value = isset($_POST['value']) ? trim(preg_replace("/\s+/", " ", $_POST['value'])) : "";

            if($value === ""){
                $this->back($table, "error", "Digite o nome.");
            }

            $similar = $model->findSimilar($value);
            if($similar && $similar['owner'] === null){
                $this->back($table, "error", "\"".$similar['value']."\" já está no catálogo.");
            }

            // Se alguma loja já tinha esse item, use "Promover" para juntar as referências
            $model->add(mb_substr($value, 0, databaseController::MAX_LENGTH[$table]), true);
            $this->back($table, "success", "\"".$value."\" adicionado ao catálogo padrão.");
        }

        public function renomear($table = "", $id = ""){
            $this->guard();
            $table = $this->table($table);
            $model = new $table();
            $value = isset($_POST['value']) ? trim(preg_replace("/\s+/", " ", $_POST['value'])) : "";

            if($value === "" || !$model->isGlobal($id)){
                $this->back($table, "error", "Não foi possível renomear.");
            }

            $similar = $model->findSimilar($value, $id);
            if($similar && $similar['owner'] === null){
                $this->back($table, "error", "Já existe \"".$similar['value']."\" no catálogo. Use \"Juntar\" para unificar.");
            }

            $model->update(mb_substr($value, 0, databaseController::MAX_LENGTH[$table]), $id);
            $this->back($table, "success", "Nome alterado para todas as lojas.");
        }

        public function ativar($table = "", $id = "", $active = "1"){
            $this->guard();
            $table = $this->table($table);
            $model = new $table();

            $model->setActive($id, $active === "1");
            $this->back($table, "success", $active === "1" ? "Item ativado." : "Item desativado: não aparece mais nos cadastros novos, mas os registros antigos continuam com o nome.");
        }

        // Junta um item do catálogo em outro (duplicados)
        public function juntar($table = "", $id = ""){
            $this->guard();
            $table = $this->table($table);
            $model = new $table();
            $into = isset($_POST['into']) ? (int) $_POST['into'] : 0;

            if(!$model->isGlobal($id) || !$model->isGlobal($into) || (int) $id === $into){
                $this->back($table, "error", "Escolha outro item do catálogo para juntar.");
            }

            $ok = $model->merge($id, $into);
            $this->back($table, $ok ? "success" : "error", $ok ? "Itens unificados: estoque e O.S passaram para o item escolhido." : "Não foi possível unificar.");
        }

        // Leva os itens das lojas (mesmo nome) para o catálogo
        public function promover($table = ""){
            $this->guard();
            $table = $this->table($table);
            $model = new $table();

            $ids = isset($_POST['ids']) ? array_filter(array_map("intval", explode(",", $_POST['ids']))) : [];
            $name = isset($_POST['name']) ? trim(preg_replace("/\s+/", " ", $_POST['name'])) : "";

            if(empty($ids) || $name === ""){
                $this->back($table, "error", "Nada para promover.");
            }

            $result = $model->promote($ids, mb_substr($name, 0, databaseController::MAX_LENGTH[$table]));
            $this->back($table, $result ? "success" : "error", $result ? "\"".$name."\" agora faz parte do catálogo padrão. As lojas que tinham o item passaram a usar o do catálogo." : "Não foi possível promover.");
        }

        // Sugestões das lojas
        public function sugestao($id = "", $action = ""){
            $this->guard();

            $brand = new Brand();
            $connect = $brand->connection();

            $query = $connect->prepare("SELECT * FROM catalog_suggestions WHERE id = :id AND status = 'pendente'");
            $query->bindValue(":id", (int) $id);
            $query->execute();
            $suggestion = $query->fetch();

            $class = $suggestion ? array_search($suggestion['table_name'], Catalog::CLASSES) : false;

            if(!$suggestion || !$class){
                $this->back(TABLES[0], "error", "Sugestão não encontrada.");
            }

            if($action == "aplicar"){
                $model = new $class();
                $model->update(mb_substr($suggestion['suggestion'], 0, databaseController::MAX_LENGTH[$class]), $suggestion['item_id']);
            }

            $update = $connect->prepare("UPDATE catalog_suggestions SET status = :status WHERE id = :id");
            $update->bindValue(":status", $action == "aplicar" ? "aplicada" : "recusada");
            $update->bindValue(":id", (int) $id);
            $update->execute();

            $this->back($class, "success", $action == "aplicar" ? "Correção aplicada no catálogo." : "Sugestão recusada.");
        }
    }
?>
