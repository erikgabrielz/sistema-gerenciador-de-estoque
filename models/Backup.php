<?php

    // Gera uma cópia do banco de dados em SQL (Configurações > Backup)
    class Backup extends Model{

        // Em produção, a pasta fica no document root, mas é bloqueada pelo .htaccess local.
        public static function dir(){
            $custom = getenv("MANUTENCAOPRO_BACKUP_DIR");
            if($custom !== false && $custom !== ""){
                return $custom;
            }

            if(defined("ENVIRONMENT") && ENVIRONMENT === "production"){
                return dirname(__DIR__).DIRECTORY_SEPARATOR."backups";
            }

            return dirname(__DIR__, 2).DIRECTORY_SEPARATOR."backups";
        }

        public static function statusFile(){
            return self::dir().DIRECTORY_SEPARATOR."ultimo-backup.json";
        }

        // Grava o banco inteiro compactado (.sql.gz) e mantém só os $keep mais recentes
        public function saveToDisk($keep = 14){
            $dir = self::dir();
            if(!is_dir($dir) && !@mkdir($dir, 0700, true)){
                throw new RuntimeException("Não foi possível criar a pasta ".$dir);
            }

            $accessRules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
                ."<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
            if(file_put_contents($dir.DIRECTORY_SEPARATOR.".htaccess", $accessRules, LOCK_EX) === false){
                throw new RuntimeException("Não foi possível proteger a pasta de backups contra acesso pela web.");
            }

            $file = $dir.DIRECTORY_SEPARATOR."backup-".date("Y-m-d-His").".sql.gz";
            $sql = $this->dump();
            if(file_put_contents($file, gzencode($sql, 6)) === false){
                throw new RuntimeException("Não foi possível gravar ".$file);
            }

            $files = glob($dir.DIRECTORY_SEPARATOR."backup-*.sql.gz");
            rsort($files);
            foreach(array_slice($files, $keep) as $old){
                @unlink($old);
            }

            $status = ["file" => basename($file), "size" => filesize($file), "date" => date("Y-m-d H:i:s"), "kept" => min(count($files), $keep), "dir" => $dir];
            file_put_contents(self::statusFile(), json_encode($status));
            return $status;
        }

        public function dump(){
            global $config;

            $lines = [];
            $lines[] = "-- Backup ".APP_NAME." - banco `".$config['dbname']."`";
            $lines[] = "-- Gerado em ".date("d/m/Y H:i:s");
            $lines[] = "-- Para restaurar: phpMyAdmin > selecione o banco > Importar este arquivo";
            $lines[] = "";
            $lines[] = "SET NAMES utf8mb4;";
            $lines[] = "SET FOREIGN_KEY_CHECKS = 0;";
            $lines[] = "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';";
            $lines[] = "";

            $tables = $this->connect->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

            foreach($tables as $table){
                $create = $this->connect->query("SHOW CREATE TABLE `".$table."`")->fetch(PDO::FETCH_NUM);

                $lines[] = "-- --------------------------------------------------------";
                $lines[] = "-- Tabela `".$table."`";
                $lines[] = "DROP TABLE IF EXISTS `".$table."`;";
                $lines[] = $create[1].";";
                $lines[] = "";

                $rows = $this->connect->query("SELECT * FROM `".$table."`", PDO::FETCH_ASSOC);

                foreach($rows as $row){
                    $values = array_map(function($value){
                        return $value === null ? "NULL" : $this->connect->quote($value);
                    }, array_values($row));

                    $lines[] = "INSERT INTO `".$table."` (`".implode("`, `", array_keys($row))."`) VALUES (".implode(", ", $values).");";
                }

                $lines[] = "";
            }

            $lines[] = "SET FOREIGN_KEY_CHECKS = 1;";

            return implode("\n", $lines)."\n";
        }

        // Quantidade de registros por tabela (mostrado na tela de backup)
        public function summary(){
            $result = [];
            $tables = $this->connect->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

            foreach($tables as $table){
                $result[$table] = (int) $this->connect->query("SELECT COUNT(*) FROM `".$table."`")->fetchColumn();
            }

            return $result;
        }

        // ---------- Dados de uma loja (exportação / LGPD) ----------

        private function rows($sql, $params){
            $query = $this->connect->prepare($sql);
            foreach($params as $key => $value){
                $query->bindValue($key, $value);
            }
            $query->execute();
            return $query->fetchAll(PDO::FETCH_ASSOC);
        }

        // Todos os dados da loja, sem dados de outras lojas nem senhas
        public function exportStore($user_id){
            // Garante que as tabelas novas existam antes de exportar
            new PosSale(); new StockPurchase(); new CashSession(); new Subscription(); new Audit(); new Branch(); new Partnership();

            $user = [":user" => (int) $user_id];
            $orders = "SELECT id FROM orders WHERE user_created = :user";

            $data = [
                "sistema" => APP_NAME,
                "gerado_em" => date("c"),
                "conta" => $this->rows("SELECT id, name, email, user, created FROM users WHERE id = :user", $user),
                "equipe" => $this->rows("SELECT id, name, email, user, role, status, created FROM users WHERE store_id = :user ORDER BY id", $user),
                "parcerias" => $this->rows("SELECT id, owner_store, partner_store, status, branches, show_quantity, show_price, note, created, revoked_at, views, last_view FROM partnerships WHERE owner_store = :user OR partner_store = :user2 ORDER BY id", $user + [":user2" => (int) $user_id]),
                "filiais" => $this->rows("SELECT * FROM branches WHERE store_id = :user ORDER BY id", $user),
                "transferencias" => $this->rows("SELECT * FROM stock_transfers WHERE store_id = :user ORDER BY id", $user),
                "itens_transferencias" => $this->rows("SELECT i.* FROM stock_transfer_items i INNER JOIN stock_transfers t ON t.id = i.transfer_id WHERE t.store_id = :user ORDER BY i.id", $user),
                "pagamentos" => $this->rows("SELECT * FROM payments WHERE store_id = :user ORDER BY id", $user),
                "caixas" => $this->rows("SELECT * FROM cash_sessions WHERE store_id = :user ORDER BY id", $user),
                "sangrias_e_suprimentos" => $this->rows("SELECT * FROM cash_moves WHERE store_id = :user ORDER BY id", $user),
                "fluxo_de_caixa" => $this->rows("SELECT * FROM cash_entries WHERE store_id = :user ORDER BY id", $user),
                "vendas_pdv" => $this->rows("SELECT * FROM pos_sales WHERE store_id = :user ORDER BY id", $user),
                "itens_vendas_pdv" => $this->rows("SELECT i.* FROM pos_sale_items i INNER JOIN pos_sales v ON v.id = i.sale_id WHERE v.store_id = :user ORDER BY i.id", $user),
                "compras" => $this->rows("SELECT * FROM stock_purchases WHERE store_id = :user ORDER BY id", $user),
                "itens_compras" => $this->rows("SELECT i.* FROM stock_purchase_items i INNER JOIN stock_purchases p ON p.id = i.purchase_id WHERE p.store_id = :user ORDER BY i.id", $user),
                "movimentacao_estoque" => $this->rows("SELECT * FROM stock_movements WHERE store_id = :user ORDER BY id", $user),
                "faturas_assinatura" => $this->rows("SELECT * FROM invoices WHERE store_id = :user ORDER BY id", $user),
                "registro_de_atividades" => $this->rows("SELECT a.created, u.name AS pessoa, a.action, a.entity_id, a.details, a.ip FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.store_id = :user ORDER BY a.id", $user),
                "configuracoes" => array_values(array_filter($this->rows("SELECT name, value FROM settings WHERE user_id = :user", $user), function($row){
                    return !in_array($row['name'], ["smtp_pass"]);
                })),
                "clientes" => $this->rows("SELECT * FROM clients WHERE user_created = :user ORDER BY id", $user),
                "ordens_de_servico" => $this->rows("SELECT * FROM orders WHERE user_created = :user ORDER BY id", $user),
                "pecas_das_os" => $this->rows("SELECT * FROM order_parts WHERE order_id IN (".$orders.") ORDER BY id", $user),
                "historico_das_os" => $this->rows("SELECT * FROM order_history WHERE order_id IN (".$orders.") ORDER BY id", $user),
                "fotos_das_os" => $this->rows("SELECT id, order_id, file, created_at FROM order_photos WHERE order_id IN (".$orders.") ORDER BY id", $user),
                "assinaturas" => $this->rows("SELECT order_id, image, name, document, ip, agent, hash, created FROM order_signatures WHERE order_id IN (".$orders.") ORDER BY id", $user),
                "estoque" => $this->rows("SELECT * FROM stock WHERE user_created = :user ORDER BY id", $user),
                "vendas" => $this->rows("SELECT * FROM sales WHERE user_sale = :user ORDER BY id", $user),
                "mensagens_whatsapp" => $this->rows("SELECT * FROM whatsapp_log WHERE user_id = :user ORDER BY id", $user)
            ];

            // Nomes dos cadastros usados (catálogo padrão + itens da loja), para o arquivo ser legível sozinho
            foreach(Catalog::TABLES as $table => $column){
                $data["cadastros_".$table] = $this->rows("SELECT id, `".$column."` AS nome, owner IS NULL AS catalogo_padrao FROM `".$table."` WHERE owner IS NULL OR owner = :user ORDER BY id", $user);
            }

            return $data;
        }
    }
