<?php

    // Registro de atividades: quem fez o quê e quando, em cada loja
    class Audit extends Model{

        private static $installed = false;
        private static $instance = null;

        // Ação => texto para a tela
        const ACTIONS = [
            "login" => "Entrou no sistema",
            "os_criada" => "Criou O.S",
            "os_editada" => "Editou O.S",
            "os_status" => "Mudou o status da O.S",
            "os_apagada" => "Apagou O.S",
            "os_garantia" => "Registrou retorno em garantia",
            "os_analise" => "Registrou análise de garantia",
            "os_assinatura_removida" => "Removeu assinatura da O.S",
            "os_assinatura_tecnico" => "Assinou a O.S como técnico",
            "assinatura_tecnico" => "Assinatura do técnico",
            "termos_aceitos" => "Aceitou os termos de uso",
            "os_pagamento" => "Recebeu pagamento da O.S",
            "os_estorno" => "Estornou pagamento da O.S",
            "caixa_aberto" => "Abriu o caixa",
            "caixa_movimento" => "Sangria / suprimento",
            "caixa_fechado" => "Fechou o caixa",
            "pdv_venda" => "Vendeu no PDV",
            "pdv_cancelada" => "Cancelou venda do PDV",
            "estoque_compra" => "Registrou compra de estoque",
            "estoque_ajuste" => "Ajustou quantidade do estoque",
            "estoque_transferencia" => "Transferiu peças entre filiais",
            "filial" => "Alterou as filiais",
            "modulo" => "Mudança de módulo da assinatura",
            "parceria" => "Parceria de estoque",
            "app_android" => "App de remoção de vírus",
            "estoque_criado" => "Adicionou item ao estoque",
            "estoque_editado" => "Editou item do estoque",
            "estoque_apagado" => "Apagou item do estoque",
            "estoque_venda" => "Vendeu item do estoque",
            "cliente_apagado" => "Apagou cliente",
            "caixa_lancamento" => "Lançou no caixa",
            "caixa_editado" => "Editou lançamento do caixa",
            "caixa_pago" => "Deu baixa em conta",
            "caixa_apagado" => "Apagou lançamento do caixa",
            "caixa_saldo" => "Alterou o saldo inicial do caixa",
            "config_salva" => "Alterou configurações",
            "equipe" => "Alterou a equipe",
            "dados_exportados" => "Exportou os dados da loja",
            "backup_completo" => "Baixou o backup completo",
            "backup_restaurado" => "Restaurou um backup da loja"
        ];

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `audit_log` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `store_id` int(11) NOT NULL,
                      `user_id` int(11) NOT NULL,
                      `action` varchar(40) NOT NULL,
                      `entity_id` int(11) DEFAULT NULL,
                      `details` varchar(500) NOT NULL DEFAULT '',
                      `ip` varchar(45) NOT NULL DEFAULT '',
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      PRIMARY KEY (`id`),
                      KEY `idx_audit_store` (`store_id`, `created`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // Audit::log("os_status", 15, "Aberta → Em andamento")
        public static function log($action, $entityId = null, $details = "", $storeId = null, $userId = null){
            try{
                if(self::$instance === null){
                    self::$instance = new Audit();
                }

                $store = $storeId !== null ? $storeId : (isset($_SESSION['id']) ? $_SESSION['id'] : 0);
                $user = $userId !== null ? $userId : Access::userId();

                if(empty($store) || empty(self::$instance->connect)){
                    return;
                }

                $sql = self::$instance->connect->prepare("INSERT INTO audit_log (store_id, user_id, action, entity_id, details, ip) VALUES (:store, :user, :action, :entity, :details, :ip)");
                $sql->bindValue(":store", (int) $store);
                $sql->bindValue(":user", (int) $user);
                $sql->bindValue(":action", $action);
                $sql->bindValue(":entity", $entityId === null ? null : (int) $entityId, $entityId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $sql->bindValue(":details", mb_substr((string) $details, 0, 500));
                $sql->bindValue(":ip", substr(CLIENT_IP, 0, 45));
                $sql->execute();
            }catch(Exception $error){
                // O registro nunca pode impedir a operação
                error_log("Audit: ".$error->getMessage());
            }
        }

        // Atividades da loja, com filtros
        public function list($store, $filters = [], $limit = 300){
            $where = ["a.store_id = :store"];
            $params = [":store" => (int) $store];

            if(!empty($filters['user'])){
                $where[] = "a.user_id = :user";
                $params[":user"] = (int) $filters['user'];
            }

            if(!empty($filters['action']) && isset(self::ACTIONS[$filters['action']])){
                $where[] = "a.action = :action";
                $params[":action"] = $filters['action'];
            }

            if(!empty($filters['start'])){
                $where[] = "a.created >= :start";
                $params[":start"] = $filters['start']." 00:00:00";
            }

            if(!empty($filters['end'])){
                $where[] = "a.created <= :end";
                $params[":end"] = $filters['end']." 23:59:59";
            }

            $sql = $this->connect->prepare("
                SELECT a.*, u.name AS user_name
                FROM audit_log a
                LEFT JOIN users u ON u.id = a.user_id
                WHERE ".implode(" AND ", $where)."
                ORDER BY a.id DESC
                LIMIT ".(int) $limit
            );
            foreach($params as $key => $value){
                $sql->bindValue($key, $value);
            }
            $sql->execute();

            return $sql->fetchAll();
        }
    }
?>
