<?php
    // Tarefa diária (rodar pelo Agendador de Tarefas do Windows ou pelo cron):
    //   1. backup do banco inteiro, compactado, fora da pasta do site (guarda os 14 últimos)
    //   2. gera as faturas do mês (a partir do dia de cobrança)
    //   3. atualiza a liberação do app de remoção de vírus conforme o módulo de cada loja
    // Uso: php scripts/backup.php
    if(PHP_SAPI !== "cli"){
        http_response_code(403);
        exit("Somente pela linha de comando.");
    }

    chdir(dirname(__DIR__));
    $_SERVER['REMOTE_ADDR'] = "127.0.0.1";
    require_once("config.php");

    spl_autoload_register(function ($class){
        foreach(["models", "system"] as $dir){
            if(file_exists($dir."/".$class.".php")){
                require_once($dir."/".$class.".php");
                return;
            }
        }
    });

    $log = function($text){ echo "[".date("Y-m-d H:i:s")."] ".$text.PHP_EOL; };
    $exit = 0;

    try{
        $status = (new Backup())->saveToDisk(14);
        $log("Backup salvo: ".$status['dir'].DIRECTORY_SEPARATOR.$status['file']." (".round($status['size'] / 1024)." KB)");
    }catch(Throwable $error){
        $log("ERRO no backup: ".$error->getMessage());
        $exit = 1;
    }

    try{
        $sub = new Subscription();
        $count = $sub->generateMonthly();
        $log("Faturas do mês geradas: ".$count);
        $log("Avisos automáticos (testes encerrados / bloqueios): ".$sub->dailyNotices());
        foreach($sub->stores() as $store){
            $sub->syncAntivirus((int) $store['id']);
        }
        $log("Liberação do app de vírus atualizada.");
    }catch(Throwable $error){
        $log("ERRO nas tarefas da assinatura: ".$error->getMessage());
        $exit = 1;
    }

    exit($exit);
?>
