<?php

    // Gera uma cópia do banco de dados em SQL (Configurações > Backup)
    class Backup extends Model{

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
            $user = [":user" => (int) $user_id];
            $orders = "SELECT id FROM orders WHERE user_created = :user";

            $data = [
                "sistema" => APP_NAME,
                "gerado_em" => date("c"),
                "conta" => $this->rows("SELECT id, name, email, user, created FROM users WHERE id = :user", $user),
                "configuracoes" => array_values(array_filter($this->rows("SELECT name, value FROM settings WHERE user_id = :user", $user), function($row){
                    return !in_array($row['name'], ["smtp_pass"]);
                })),
                "clientes" => $this->rows("SELECT * FROM clients WHERE user_created = :user ORDER BY id", $user),
                "ordens_de_servico" => $this->rows("SELECT * FROM orders WHERE user_created = :user ORDER BY id", $user),
                "pecas_das_os" => $this->rows("SELECT * FROM order_parts WHERE order_id IN (".$orders.") ORDER BY id", $user),
                "historico_das_os" => $this->rows("SELECT * FROM order_history WHERE order_id IN (".$orders.") ORDER BY id", $user),
                "fotos_das_os" => $this->rows("SELECT id, order_id, file, created_at FROM order_photos WHERE order_id IN (".$orders.") ORDER BY id", $user),
                "assinaturas" => $this->rows("SELECT order_id, name, document, ip, agent, hash, created FROM order_signatures WHERE order_id IN (".$orders.") ORDER BY id", $user),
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
