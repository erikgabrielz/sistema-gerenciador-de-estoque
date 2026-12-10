<?php
    class Model{
        protected $connect;

        public function __construct(){
            global $config;

            try{
                // Timeout curto: se o MySQL travar, a página mostra o erro em vez de ficar carregando para sempre
                $this->connect = new PDO("mysql:dbname=".$config['dbname'].";host=".$config['host'], $config['dbuser'], $config['dbpass'], [
                    PDO::ATTR_TIMEOUT => 5
                ]);
                $this->connect->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

                // MySQL no mesmo fuso do PHP, senão NOW() e os filtros por data do financeiro não batem
                $this->connect->exec("SET time_zone = '".date('P')."'");
            }catch(PDOException $e){
                echo "Erro: ".$e->getMessage();
            }
        } 
    }
?>