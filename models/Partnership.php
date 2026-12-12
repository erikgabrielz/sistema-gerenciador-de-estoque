<?php

    // Parcerias: uma empresa libera para outra a CONSULTA do seu estoque (só leitura, sem custo).
    // Quem libera escolhe as filiais, se mostra quantidade e se mostra preço de venda.
    class Partnership extends Model{

        private static $installed = false;

        public function __construct(){
            parent::__construct();
            if(!self::$installed && !empty($this->connect)){
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `partnerships` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `owner_store` int(11) NOT NULL,
                      `partner_store` int(11) NOT NULL,
                      `status` varchar(10) NOT NULL DEFAULT 'ativa',
                      `branches` varchar(255) NOT NULL DEFAULT '',
                      `show_quantity` tinyint(1) NOT NULL DEFAULT 1,
                      `show_price` tinyint(1) NOT NULL DEFAULT 1,
                      `note` varchar(200) NOT NULL DEFAULT '',
                      `created_by` int(11) NOT NULL,
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      `revoked_at` datetime NULL DEFAULT NULL,
                      `views` int(11) NOT NULL DEFAULT 0,
                      `last_view` datetime NULL DEFAULT NULL,
                      PRIMARY KEY (`id`),
                      UNIQUE KEY `uq_partnership` (`owner_store`, `partner_store`),
                      KEY `idx_partner` (`partner_store`, `status`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                // Quem libera pode permitir que o parceiro use as peças nas O.S dele (baixa no estoque de quem liberou)
                if($this->connect->query("SHOW COLUMNS FROM `partnerships` LIKE 'allow_use'")->rowCount() == 0){
                    $this->connect->exec("ALTER TABLE `partnerships` ADD `allow_use` tinyint(1) NOT NULL DEFAULT 0");
                }
                self::$installed = true;
            }
        }

        // Código que a empresa passa para quem vai liberar o estoque para ela (ex.: K7Q2-M9XA)
        public function code($store){
            $code = Setting::get("partner_code", $store);
            if($code === ""){
                $alphabet = "ABCDEFGHJKMNPQRSTUVWXYZ23456789";
                do{
                    $code = "";
                    for($i = 0; $i < 8; $i++) $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                    $code = substr($code, 0, 4)."-".substr($code, 4);
                }while($this->storeByCode($code));
                (new Setting())->save($store, ["partner_code" => $code]);
            }
            return $code;
        }

        public function newCode($store){
            (new Setting())->save($store, ["partner_code" => ""]);
            return $this->code($store);
        }

        public function storeByCode($code){
            $code = strtoupper(preg_replace("/[^A-Za-z0-9]/", "", (string) $code));
            if(strlen($code) !== 8) return 0;
            $sql = $this->connect->prepare("SELECT s.user_id FROM settings s INNER JOIN users u ON u.id = s.user_id AND u.store_id IS NULL AND u.status = 1 WHERE s.name = 'partner_code' AND REPLACE(s.value, '-', '') = :c LIMIT 1");
            $sql->execute([":c" => $code]);
            return (int) $sql->fetchColumn();
        }

        // Libera (ou reativa) o estoque desta loja para a loja dona do código
        public function grant($owner, $partner, $options){
            $sql = $this->connect->prepare("
                INSERT INTO partnerships (owner_store, partner_store, status, branches, show_quantity, show_price, allow_use, note, created_by)
                VALUES (:o, :p, 'ativa', :b, :q, :pr, :au, :n, :u)
                ON DUPLICATE KEY UPDATE status = 'ativa', revoked_at = NULL, branches = VALUES(branches), show_quantity = VALUES(show_quantity), show_price = VALUES(show_price), allow_use = VALUES(allow_use), note = VALUES(note)
            ");
            $sql->execute([":o" => (int) $owner, ":p" => (int) $partner, ":b" => $options['branches'], ":q" => $options['show_quantity'], ":pr" => $options['show_price'], ":au" => $options['allow_use'], ":n" => $options['note'], ":u" => Access::userId()]);
            $id = $this->connect->prepare("SELECT id FROM partnerships WHERE owner_store = :o AND partner_store = :p");
            $id->execute([":o" => (int) $owner, ":p" => (int) $partner]);
            return (int) $id->fetchColumn();
        }

        public function update($id, $owner, $options){
            $sql = $this->connect->prepare("UPDATE partnerships SET branches = :b, show_quantity = :q, show_price = :pr, allow_use = :au, note = :n WHERE id = :id AND owner_store = :o");
            $sql->execute([":b" => $options['branches'], ":q" => $options['show_quantity'], ":pr" => $options['show_price'], ":au" => $options['allow_use'], ":n" => $options['note'], ":id" => (int) $id, ":o" => (int) $owner]);
            return $sql->rowCount() >= 0;
        }

        // Quem liberou revoga; quem recebeu pode remover da lista dele. As duas acabam com o acesso.
        public function revoke($id, $store){
            $sql = $this->connect->prepare("UPDATE partnerships SET status = 'revogada', revoked_at = NOW() WHERE id = :id AND (owner_store = :s OR partner_store = :s2) AND status = 'ativa'");
            $sql->execute([":id" => (int) $id, ":s" => (int) $store, ":s2" => (int) $store]);
            return $sql->rowCount() > 0;
        }

        public function get($id){
            $sql = $this->connect->prepare("SELECT * FROM partnerships WHERE id = :id");
            $sql->execute([":id" => (int) $id]);
            return $sql->fetch();
        }

        private function storeInfo(){
            return "
                (SELECT value FROM settings st WHERE st.user_id = %1\$s AND st.name = 'store_name') AS store_name,
                (SELECT value FROM settings st WHERE st.user_id = %1\$s AND st.name = 'store_phone') AS store_phone,
                (SELECT value FROM settings st WHERE st.user_id = %1\$s AND st.name = 'store_whatsapp') AS store_whatsapp,
                (SELECT value FROM settings st WHERE st.user_id = %1\$s AND st.name = 'store_address') AS store_address
            ";
        }

        // Empresas para quem eu liberei
        public function given($store){
            $sql = $this->connect->prepare("SELECT p.*, ".sprintf($this->storeInfo(), "p.partner_store")." FROM partnerships p WHERE p.owner_store = :s ORDER BY p.status = 'ativa' DESC, p.id DESC");
            $sql->execute([":s" => (int) $store]);
            return $sql->fetchAll();
        }

        // Empresas que liberaram o estoque para mim (ativas)
        public function received($store){
            $sql = $this->connect->prepare("
                SELECT p.*, ".sprintf($this->storeInfo(), "p.owner_store")."
                FROM partnerships p INNER JOIN users u ON u.id = p.owner_store AND u.status = 1
                WHERE p.partner_store = :s AND p.status = 'ativa' ORDER BY p.id DESC
            ");
            $sql->execute([":s" => (int) $store]);
            return $sql->fetchAll();
        }

        // Estoque das empresas parceiras para aparecer junto do meu na lista (só leitura, sem custo)
        public function partnerItems($store){
            $items = [];
            foreach($this->received($store) as $partnership){
                $owner = $partnership['store_name'] ?: "Empresa parceira";
                foreach($this->stock($partnership, false) as $row){
                    $row['partner'] = (int) $partnership['id'];
                    $row['partner_name'] = $owner;
                    $row['partner_phone'] = $row['branch_phone'] ?: ($partnership['store_whatsapp'] ?: $partnership['store_phone']);
                    $row['id'] = "p".$partnership['id']."-".$row['id'];
                    $items[] = $row;
                }
            }
            return $items;
        }

        // Peças dos parceiros que esta loja pode usar nas O.S (parceria ativa com "usar peças" ligado).
        // O valor para quem usa é o preço de venda de quem liberou. Sem preço de venda cadastrado,
        // vale o preço de custo dela (para a dona não receber R$ 0 pela peça).
        public function usableItems($store, $onlyAvailable = true){
            $items = [];
            foreach($this->received($store) as $p){
                if(!(int) $p['allow_use']) continue;
                $branches = array_filter(array_map("intval", explode(",", (string) $p['branches'])));
                $branchSql = empty($branches) ? "b.active = 1" : "b.active = 1 AND b.id IN (".implode(",", $branches).")";
                $sql = $this->connect->prepare("
                    SELECT s.id, CONCAT_WS(' - ', CONCAT_WS(' ', c.category, pr.product), br.brand) AS description, t.type,
                           s.quantity, COALESCE(NULLIF(s.sale_price, 0), s.price, 0) AS price, b.name AS branch_name, b.phone AS branch_phone
                    FROM stock s
                    LEFT JOIN categories c ON c.id = s.category LEFT JOIN products pr ON pr.id = s.product LEFT JOIN brands br ON br.id = s.brand
                    LEFT JOIN types t ON t.id = s.type
                    INNER JOIN branches b ON b.id = s.branch_id
                    WHERE s.user_created = :o AND ".$branchSql.($onlyAvailable ? " AND s.quantity > 0" : "")."
                    ORDER BY c.category, pr.product
                ");
                $sql->execute([":o" => (int) $p['owner_store']]);
                foreach($sql->fetchAll() as $row){
                    $row['partnership_id'] = (int) $p['id'];
                    $row['owner_store'] = (int) $p['owner_store'];
                    $row['partner_name'] = $p['store_name'] ?: "Empresa parceira";
                    $row['show_quantity'] = (int) $p['show_quantity'];
                    $items[(int) $row['id']] = $row;
                }
            }
            return $items;
        }

        // Uma peça do parceiro, conferindo de novo a parceria (na hora de salvar e de dar baixa)
        public function usableItem($store, $stockId, $onlyAvailable = true){
            $items = $this->usableItems($store, $onlyAvailable);
            return isset($items[(int) $stockId]) ? $items[(int) $stockId] : null;
        }

        // Avisa a empresa dona das peças pelo WhatsApp e registra nas atividades dela.
        // $event: "reserva" (peça entrou na O.S), "liberada" (saiu da O.S ou O.S cancelada) ou "baixa" (O.S concluída).
        // Envia pelo WhatsApp de quem usou a peça; se não estiver conectado, pelo da própria dona (mensagem para ela mesma).
        // Devolve ["ok", "error", "owner_name", "phone", "text"] para a tela avisar quem salvou a O.S.
        public static function notifyOwner($owner, $partnerStore, $orderId, $items, $event){
            $owner = (int) $owner;
            $partnerStore = (int) $partnerStore;
            $partnerName = Setting::get("store_name", $partnerStore) ?: "Empresa parceira";
            $ownerName = Setting::get("store_name", $owner) ?: "parceiro";
            $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
            $clean = function($d){ return trim(preg_replace("/ \(estoque de .*\)$/", "", (string) $d)); };

            $total = 0;
            $lines = [];
            foreach($items as $item){
                $qty = (int) $item['quantity'];
                $price = isset($item['price']) ? (float) $item['price'] : 0;
                $total += $qty * $price;
                $lines[] = "• ".$qty."x ".$clean($item['description'])
                    .($price > 0 ? " · ".$money($price)." cada" : "")
                    .(!empty($item['branch_name']) ? " (".$item['branch_name'].")" : "");
            }

            // Dados da O.S para a dona saber do que se trata (sem dados do cliente)
            $order = null;
            try{
                $found = (new Order())->getOrder((int) $orderId, $partnerStore);
                $order = $found ? $found[0] : null;
            }catch(Throwable $e){}

            // Texto: o modelo que a loja que usou a peça personalizou em Configurações > Mensagens do WhatsApp
            $keys = ["reserva" => "msg_parceria_reserva", "liberada" => "msg_parceria_cancelada", "baixa" => "msg_parceria_baixa"];
            $key = $keys[$event] ?? "msg_parceria_reserva";
            $template = trim((string) Setting::get($key, $partnerStore));
            if($template === ""){
                $template = Setting::DEFAULTS[$key];
            }
            $text = self::fillTemplate($template, [
                "parceira" => $ownerName,
                "loja" => $partnerName,
                "os" => (string) (int) $orderId,
                "pecas" => implode("\n", $lines),
                "total" => $total > 0 ? $money($total) : "",
                "aparelho" => $order && !empty($order['model']) ? $order['model'] : "",
                "prazo" => $order && !empty($order['deadline']) ? date("d/m/Y", strtotime($order['deadline'])) : "",
                "responsavel" => isset($_SESSION['name']) ? (string) $_SESSION['name'] : "",
                "contato" => (string) (Setting::get("store_whatsapp", $partnerStore) ?: Setting::get("store_phone", $partnerStore))
            ]);
            $activity = $event === "reserva" ? " reservou " : ($event === "liberada" ? " cancelou a reserva de " : " deu baixa em ");

            Audit::log("parceria", (int) $orderId, $partnerName.$activity.implode(", ", array_map(function($item) use ($clean){ return (int) $item['quantity']."x ".$clean($item['description']); }, $items))." (O.S #".(int) $orderId.")", $owner, $owner);

            // Número da dona: WhatsApp da loja, telefone da filial onde está a peça ou telefone da loja
            $phone = "";
            foreach([Setting::get("store_whatsapp", $owner), isset($items[0]['branch_phone']) ? $items[0]['branch_phone'] : "", Setting::get("store_phone", $owner)] as $candidate){
                $digits = preg_replace("/\D/", "", (string) $candidate);
                if(strlen($digits) >= 10){
                    $phone = $digits;
                    break;
                }
            }

            $result = ["ok" => false, "error" => "", "owner_name" => $ownerName, "phone" => $phone, "text" => $text];
            if($phone === ""){
                $result['error'] = "a ".$ownerName." não tem WhatsApp/telefone em Dados da loja";
                return $result;
            }

            $tried = false;
            try{
                $whatsapp = new WhatsApp();
                foreach([$partnerStore, $owner] as $sender){
                    if(!Module::has("whatsapp", $sender)){
                        continue;
                    }
                    $tried = true;
                    // Tempo curto: se o serviço do WhatsApp estiver fora do ar, a O.S não fica esperando
                    $sent = $whatsapp->send($sender, $phone, $text, $sender === $partnerStore ? (int) $orderId : null, "parceria", 8);
                    if($sent['ok']){
                        $result['ok'] = true;
                        return $result;
                    }
                    $result['error'] = $sent['error'];
                }
            }catch(Throwable $e){
                error_log("Aviso de peça ao parceiro: ".$e->getMessage());
                $result['error'] = "falha ao falar com o serviço do WhatsApp";
            }
            if(!$tried){
                $result['error'] = "nenhuma das duas lojas está com o WhatsApp automático ativo";
            }
            return $result;
        }

        // Troca as variáveis {x} do modelo. Linha com variável vazia (ex.: sem prazo) sai inteira.
        public static function fillTemplate($template, $vars){
            $out = [];
            foreach(preg_split("/\r\n|\n/", (string) $template) as $line){
                $empty = false;
                $line = preg_replace_callback("/\{([a-z_]+)\}/", function($m) use ($vars, &$empty){
                    if(!array_key_exists($m[1], $vars)) return $m[0];
                    if(trim((string) $vars[$m[1]]) === "") $empty = true;
                    return (string) $vars[$m[1]];
                }, $line);
                if(!$empty){
                    $out[] = $line;
                }
            }
            return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $out)));
        }

        // Texto curto para a tela de quem salvou a O.S, com link para mandar na mão se o automático falhar
        public static function noticeText($results){
            $out = "";
            foreach($results as $r){
                if($r['ok']){
                    $out .= " ".htmlspecialchars($r['owner_name'])." foi avisada pelo WhatsApp.";
                }elseif($r['phone'] !== ""){
                    $phone = strlen($r['phone']) <= 11 ? "55".$r['phone'] : $r['phone'];
                    $out .= " Não consegui avisar ".htmlspecialchars($r['owner_name'])." automaticamente (".htmlspecialchars($r['error']).")."
                        ." <a href=\"https://wa.me/".$phone."?text=".rawurlencode($r['text'])."\" target=\"_blank\" rel=\"noopener\" style=\"color:inherit;font-weight:700;text-decoration:underline\">Avisar pelo WhatsApp</a>";
                }else{
                    $out .= " Não consegui avisar ".htmlspecialchars($r['owner_name']).": ".htmlspecialchars($r['error']).".";
                }
            }
            return $out;
        }

        // Parcerias em que a empresa liberou só a consulta (para explicar por que as peças não aparecem na O.S)
        public function consultOnly($store){
            return array_values(array_filter($this->received($store), function($p){ return !(int) $p['allow_use']; }));
        }

        // Peças do meu estoque que parceiros usaram em O.S deles
        public function usedByPartners($owner, $limit = 100){
            $sql = $this->connect->prepare("
                SELECT op.description, op.quantity, op.cost, o.id AS order_id, o.status, o.finished_at, o.created_at, o.user_created AS partner_store,
                       (SELECT value FROM settings st WHERE st.user_id = o.user_created AND st.name = 'store_name') AS partner_name
                FROM order_parts op INNER JOIN orders o ON o.id = op.order_id
                WHERE op.partner_store = :o
                ORDER BY o.id DESC LIMIT ".(int) $limit
            );
            $sql->execute([":o" => (int) $owner]);
            return $sql->fetchAll();
        }

        // Estoque que o parceiro pode ver (nunca o custo)
        public function stock($partnership, $countView = true){
            $branches = array_filter(array_map("intval", explode(",", (string) $partnership['branches'])));
            $branchSql = empty($branches) ? "b.active = 1" : "b.active = 1 AND b.id IN (".implode(",", $branches).")";
            $sql = $this->connect->prepare("
                SELECT s.id, COALESCE(c.category, '') AS category, COALESCE(p.product, '') AS product, COALESCE(br.brand, '') AS brand, COALESCE(t.type, '') AS type, COALESCE(e.extra, '') AS extra, s.quantity, COALESCE(NULLIF(s.sale_price, 0), s.price) AS sale_price, b.name AS branch_name, b.phone AS branch_phone
                FROM stock s
                LEFT JOIN categories c ON c.id = s.category LEFT JOIN products p ON p.id = s.product LEFT JOIN brands br ON br.id = s.brand
                LEFT JOIN types t ON t.id = s.type LEFT JOIN extras e ON e.id = s.extra
                INNER JOIN branches b ON b.id = s.branch_id
                WHERE s.user_created = :o AND ".$branchSql." AND s.quantity > 0
                ORDER BY c.category, p.product
            ");
            $sql->execute([":o" => (int) $partnership['owner_store']]);
            $rows = $sql->fetchAll();
            foreach($rows as &$row){
                if(!(int) $partnership['show_price']) $row['sale_price'] = null;
                if(!(int) $partnership['show_quantity']) $row['quantity'] = null;
            }
            if($countView){
                $this->connect->prepare("UPDATE partnerships SET views = views + 1, last_view = NOW() WHERE id = :id")->execute([":id" => (int) $partnership['id']]);
            }
            return $rows;
        }
    }
?>
