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
        // O custo para quem usa é o preço de venda de quem liberou; o custo real nunca sai.
        public function usableItems($store, $onlyAvailable = true){
            $items = [];
            foreach($this->received($store) as $p){
                if(!(int) $p['allow_use']) continue;
                $branches = array_filter(array_map("intval", explode(",", (string) $p['branches'])));
                $branchSql = empty($branches) ? "b.active = 1" : "b.active = 1 AND b.id IN (".implode(",", $branches).")";
                $sql = $this->connect->prepare("
                    SELECT s.id, CONCAT_WS(' - ', CONCAT_WS(' ', c.category, pr.product), br.brand) AS description, t.type,
                           s.quantity, COALESCE(s.sale_price, 0) AS price, b.name AS branch_name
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
                SELECT s.id, COALESCE(c.category, '') AS category, COALESCE(p.product, '') AS product, COALESCE(br.brand, '') AS brand, COALESCE(t.type, '') AS type, COALESCE(e.extra, '') AS extra, s.quantity, s.sale_price, b.name AS branch_name, b.phone AS branch_phone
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
