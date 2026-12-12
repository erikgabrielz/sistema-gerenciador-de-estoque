<?php

    // Configurações da loja (uma por usuário/loja): nome, logo, contatos, garantia...
    class Setting extends Model{

        private $table = "settings";
        private static $installed = false;
        private static $cache = [];

        // Valores usados quando a loja ainda não configurou nada
        const DEFAULTS = [
            "store_name" => APP_NAME,
            "store_phone" => "",
            "store_whatsapp" => "",
            "store_email" => "",
            "store_address" => "",
            "store_document" => "",
            "store_logo" => "",
            "warranty_days" => "90",
            // Fluxo de caixa: saldo que havia no caixa/conta na data de início
            "cash_opening" => "0",
            "cash_opening_date" => "",
            // Pagamentos: taxa da maquininha (%) e regras do caixa
            "fee_pix" => "0",
            "fee_debito" => "0",
            "fee_credito" => "0",
            "fee_credito_parcelado" => "0",
            "require_cash_open" => "0",
            "pos_receipt_footer" => "Obrigado pela preferência!",
            // Assinatura (configurações gerais, user_id 0, só o administrador altera)
            "saas_trial_days" => "14",
            "saas_billing_day" => "10",
            "saas_grace_days" => "5",
            "saas_due_days" => "3",
            "saas_pix_key" => "",
            "saas_pay_instructions" => "Pague pelo Pix e envie o comprovante pelo WhatsApp. A liberação é feita em até 1 dia útil.",
            "saas_whatsapp" => "",
            "saas_signup_open" => "1",
            "partner_code" => "",
            "antivirus_swap_requested" => "",
            "antivirus_download_url" => "",
            "saas_company_name" => "",
            "saas_company_doc" => "",
            "saas_company_email" => "",
            "saas_company_city" => "",
            "deadline_days" => "3",
            "warranty_text" => "Garantia de {dias} dias somente para o serviço descrito nesta ordem, a contar da data de entrega. A garantia não cobre quedas, contato com líquidos ou violação do aparelho. Aparelhos não retirados em até 90 dias após a conclusão do serviço poderão ser descartados.",

            // Ordens de serviço
            "budget_default" => "0",
            "checklist_items" => "",

            // Mensagens do WhatsApp (variáveis: {cliente} {aparelho} {os} {valor} {link} {loja})
            "msg_aguardando_aprovacao" => "Olá {cliente}! Analisamos seu {aparelho} (O.S #{os}). O orçamento ficou em {valor}. Você pode aprovar ou recusar por este link: {link}",
            "msg_aberta" => "Olá {cliente}! Recebemos seu {aparelho} aqui na {loja} (O.S #{os}). Você pode acompanhar o serviço em tempo real por este link: {link}",
            "msg_em_andamento" => "Olá {cliente}! Seu {aparelho} já está em manutenção. Acompanhe por aqui: {link}",
            "msg_concluida" => "Olá {cliente}! Seu {aparelho} está pronto para retirada! Valor: {valor}. Detalhes: {link}",
            "msg_entregue" => "Olá {cliente}! Obrigado por confiar na {loja}. Qualquer coisa com o seu {aparelho}, é só chamar. Os detalhes do serviço ficam neste link: {link}",
            "msg_via" => "Olá {cliente}! Aqui está a sua via da O.S #{os} ({aparelho}). Confira os dados, assine pelo celular e, se quiser, salve em PDF: {link_via}",
            "msg_alteracao" => "Olá {cliente}! Atualizamos a O.S #{os} do seu {aparelho}:\n{alteracoes}\nAcompanhe por aqui: {link}",
            // Avisos para a loja parceira quando uma peça do estoque dela é usada numa O.S
            "msg_parceria_reserva" => "*Reserva de peça · O.S #{os}*\nOlá, {parceira}! A *{loja}* reservou peça(s) do seu estoque pela parceria no ManutençãoPro:\n\n{pecas}\nTotal: *{total}*\n\nAparelho: {aparelho}\nPrevisão de entrega da O.S: {prazo}\nReservado por: {responsavel}\nContato da {loja}: {contato}\n\nPor favor, separe a(s) peça(s) e combine a retirada ou entrega com a {loja}. A baixa no seu estoque é automática quando o serviço for concluído, e o valor entra em Contas a receber no seu financeiro.",
            "msg_parceria_cancelada" => "*Reserva cancelada · O.S #{os}*\nOlá, {parceira}! A *{loja}* não vai mais usar esta(s) peça(s) do seu estoque:\n\n{pecas}\n\nAparelho: {aparelho}\nAlterado por: {responsavel}\nContato da {loja}: {contato}\n\nA(s) peça(s) pode(m) voltar para a venda normalmente. Nada foi baixado do seu estoque.",
            "msg_parceria_baixa" => "*Peça usada · O.S #{os} concluída*\nOlá, {parceira}! A *{loja}* concluiu o serviço e a baixa destas peças foi feita no seu estoque:\n\n{pecas}\nTotal: *{total}*\n\nAparelho: {aparelho}\nConcluído por: {responsavel}\nContato da {loja}: {contato}\n\nO valor ficou em Contas a receber no seu financeiro.",
            "msg_cancelada" => "Olá {cliente}, o serviço do seu {aparelho} (O.S #{os}) foi cancelado. Qualquer dúvida, estamos à disposição.",

            // Impressão
            "print_qr" => "1",
            "print_checklist" => "1",
            "print_signatures" => "1",
            "print_footer" => "",

            // Estoque
            "low_stock_limit" => "1",

            // E-mail (SMTP) usado para "Esqueceu a senha?"
            "smtp_host" => "",
            "smtp_port" => "587",
            "smtp_secure" => "tls",
            "smtp_user" => "",
            "smtp_pass" => "",
            "smtp_from" => "",
            "smtp_from_name" => "",

            // WhatsApp automático (envia a mensagem do status quando a O.S muda)
            // wa_server_*: endereço e token do serviço, gravados como configuração geral (user_id 0)
            "wa_server_url" => "",
            "wa_server_token" => "",
            "wa_enabled" => "0",
            "wa_auto_aguardando_aprovacao" => "1",
            "wa_auto_aberta" => "1",
            "wa_auto_em_andamento" => "1",
            "wa_auto_concluida" => "1",
            "wa_auto_entregue" => "1",
            "wa_auto_cancelada" => "1",
            "wa_auto_alteracao" => "1",
            "wa_auto_via" => "1"
        ];

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `settings` (
                      `user_id` int(11) NOT NULL,
                      `name` varchar(50) NOT NULL,
                      `value` text NOT NULL,
                      PRIMARY KEY (`user_id`, `name`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // Todas as configurações de uma loja, já com os valores padrão
        public function getAll($user_id){
            if(isset(self::$cache[$user_id])){
                return self::$cache[$user_id];
            }

            $values = self::DEFAULTS;

            $sql = $this->connect->prepare("SELECT name, value FROM ".$this->table." WHERE user_id = :user_id");
            $sql->bindValue(":user_id", $user_id);
            $sql->execute();

            foreach($sql->fetchAll() as $row){
                $values[$row['name']] = $row['value'];
            }

            return self::$cache[$user_id] = $values;
        }

        // A loja já salvou este item alguma vez? (getAll devolve o padrão quando não salvou)
        public function isSaved($user_id, $name){
            $sql = $this->connect->prepare("SELECT 1 FROM ".$this->table." WHERE user_id = :user_id AND name = :name");
            $sql->bindValue(":user_id", $user_id);
            $sql->bindValue(":name", $name);
            $sql->execute();

            return (bool) $sql->fetchColumn();
        }

        public function save($user_id, $values){
            $sql = $this->connect->prepare("REPLACE INTO ".$this->table." (user_id, name, value) VALUES (:user_id, :name, :value)");

            foreach($values as $name => $value){
                if(!array_key_exists($name, self::DEFAULTS)){
                    continue;
                }

                $sql->bindValue(":user_id", $user_id);
                $sql->bindValue(":name", $name);
                $sql->bindValue(":value", $value);
                $sql->execute();
            }

            unset(self::$cache[$user_id]);
            return true;
        }

        // Atalho para as views: Setting::get("store_name")
        // Sem $user_id, usa a loja do usuário logado
        public static function get($name, $user_id = null){
            if($user_id === null){
                $user_id = isset($_SESSION['id']) ? $_SESSION['id'] : 0;
            }

            // Uma conexão só por página, mesmo chamando várias vezes
            static $setting = null;
            if($setting === null){
                $setting = new Setting();
            }

            $values = $setting->getAll($user_id);

            return isset($values[$name]) ? $values[$name] : "";
        }

        // Dados do SMTP no formato do Mailer. Usa o do próprio usuário;
        // se ele não configurou, usa o de um administrador que tenha configurado.
        public function smtpConfig($user_id = 0){
            $owner = $user_id;

            if(empty($user_id) || $this->getAll($user_id)['smtp_host'] === ""){
                $sql = $this->connect->prepare("
                    SELECT s.user_id FROM ".$this->table." s
                    INNER JOIN users u ON u.id = s.user_id
                    WHERE s.name = 'smtp_host' AND s.value <> ''
                    ORDER BY (u.level = 1) DESC, u.id
                    LIMIT 1
                ");
                $sql->execute();
                $owner = $sql->fetchColumn();
            }

            if(empty($owner)){
                return false;
            }

            $values = $this->getAll($owner);

            if($values['smtp_host'] === "" || $values['smtp_user'] === ""){
                return false;
            }

            return [
                "host" => $values['smtp_host'],
                "port" => $values['smtp_port'],
                "secure" => $values['smtp_secure'],
                "user" => $values['smtp_user'],
                "pass" => $values['smtp_pass'],
                "from" => $values['smtp_from'],
                "from_name" => $values['smtp_from_name'] !== "" ? $values['smtp_from_name'] : $values['store_name']
            ];
        }

        // Texto da garantia com o número de dias no lugar de {dias}
        public static function warrantyText($user_id = null){
            return str_replace("{dias}", self::get("warranty_days", $user_id), self::get("warranty_text", $user_id));
        }

        // Caminho da logo (ou da logo padrão do sistema)
        public static function logoUrl($user_id = null){
            $logo = self::get("store_logo", $user_id);
            return BASE_URL."/".(!empty($logo) && file_exists($logo) ? $logo : "assets/media/tool.png");
        }

        // Itens do checklist da loja (chave => texto). Vazio = lista padrão do sistema.
        public static function checklistItems($user_id = null){
            $saved = json_decode(self::get("checklist_items", $user_id), true);

            if(empty($saved) || !is_array($saved)){
                return CHECKLIST_ITEMS;
            }

            $items = [];
            foreach($saved as $item){
                if(isset($item['key'], $item['label']) && $item['label'] !== ""){
                    $items[$item['key']] = $item['label'];
                }
            }

            return empty($items) ? CHECKLIST_ITEMS : $items;
        }

        // Itens para mostrar uma O.S já salva: os atuais + os que existiam quando a O.S foi feita
        public static function checklistItemsFor($checklist, $user_id = null){
            $items = self::checklistItems($user_id);

            foreach(array_keys((array) $checklist) as $key){
                if($key !== "_obs" && !isset($items[$key])){
                    $items[$key] = isset(CHECKLIST_ITEMS[$key]) ? CHECKLIST_ITEMS[$key] : ucfirst(str_replace("_", " ", $key));
                }
            }

            return $items;
        }

        // Liga/desliga (configurações do tipo checkbox)
        public static function enabled($name, $user_id = null){
            return self::get($name, $user_id) === "1";
        }
    }
