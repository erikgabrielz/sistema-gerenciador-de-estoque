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
    }
