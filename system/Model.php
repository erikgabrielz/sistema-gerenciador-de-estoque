<?php
    class Model{
        protected $connect;

        public function __construct(){
            global $config;

            try{
                // charset=utf8mb4: sem isso, hospedagens com padrão latin1 quebram os acentos e o JSON (lista do estoque vazia)
                // Timeout curto: se o MySQL travar, a página mostra o erro em vez de ficar carregando para sempre
                $this->connect = new PDO("mysql:dbname=".$config['dbname'].";host=".$config['host'].";charset=utf8mb4", $config['dbuser'], $config['dbpass'], [
                    PDO::ATTR_TIMEOUT => 5
                ]);
                $this->connect->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                $this->connect->exec("SET NAMES utf8mb4");

                // MySQL no mesmo fuso do PHP, senão NOW() e os filtros por data do financeiro não batem
                $this->connect->exec("SET time_zone = '".date('P')."'");
            }catch(PDOException $e){
                echo "Erro: ".$e->getMessage();
            }
        } 
    }
?>