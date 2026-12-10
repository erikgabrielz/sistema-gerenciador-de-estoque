<?php

    // Cookie de sessão só por HTTP (JavaScript não lê) e não enviado por outros sites
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== "off";
    session_set_cookie_params(["path" => "/", "secure" => $https, "httponly" => true, "samesite" => "Lax"]);
    session_start();

    // Proteções básicas do navegador
    header("X-Content-Type-Options: nosniff");
    header("X-Frame-Options: SAMEORIGIN");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    require_once('config.php');

    spl_autoload_register(function ($class){
        if(strpos($class, "Controller") && file_exists("controllers/".$class.".php")){
            require_once("controllers/".$class.".php");
        }elseif(file_exists("models/".$class.".php")){
            require_once("models/".$class.".php");
        }elseif(file_exists("system/".$class.".php")){
            require_once("system/".$class.".php");
        }
    });

    $s = new System();
    $s->run();
?>