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
                INSERT INTO partnerships (owner_store, partner_store, status, branches, show_quantity, show_price, note, created_by)
                VALUES (:o, :p, 'ativa', :b, :q, :pr, :n, :u)
                ON DUPLICATE KEY UPDATE status = 'ativa', revoked_at = NULL, branches = VALUES(branches), show_quantity = VALUES(show_quantity), show_price = VALUES(show_price), note = VALUES(note)
            ");
            $sql->execute([":o" => (int) $owner, ":p" => (int) $partner, ":b" => $options['branches'], ":q" => $options['show_quantity'], ":pr" => $options['show_price'], ":n" => $options['note'], ":u" => Access::userId()]);
            $id = $this->connect->prepare("SELECT id FROM partnerships WHERE owner_store = :o AND partner_store = :p");
            $id->execute([":o" => (int) $owner, ":p" => (int) $partner]);
            return (int) $id->fetchColumn();
        }

        public function update($id, $owner, $options){
            $sql = $this->connect->prepare("UPDATE partnerships SET branches = :b, show_quantity = :q, show_price = :pr, note = :n WHERE id = :id AND owner_store = :o");
            $sql->execute([":b" => $options['branches'], ":q" => $options['show_quantity'], ":pr" => $options['show_price'], ":n" => $options['note'], ":id" => (int) $id, ":o" => (int) $owner]);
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

        // Estoque que o parceiro pode ver (nunca o custo)
        public function stock($partnership){
            $branches = array_filter(array_map("intval", explode(",", (string) $partnership['branches'])));
            $branchSql = empty($branches) ? "b.active = 1" : "b.active = 1 AND b.id IN (".implode(",", $branches).")";
            $sql = $this->connect->prepare("
                SELECT s.id, c.category, p.product, br.brand, t.type, e.extra, s.quantity, s.sale_price, b.name AS branch_name, b.phone AS branch_phone
                FROM stock s
                INNER JOIN categories c ON c.id = s.category INNER JOIN products p ON p.id = s.product INNER JOIN brands br ON br.id = s.brand
                INNER JOIN types t ON t.id = s.type INNER JOIN extras e ON e.id = s.extra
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
            $this->connect->prepare("UPDATE partnerships SET views = views + 1, last_view = NOW() WHERE id = :id")->execute([":id" => (int) $partnership['id']]);
            return $rows;
        }
    }
?>
