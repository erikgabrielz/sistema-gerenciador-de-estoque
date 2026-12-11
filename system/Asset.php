<?php
    // Endereço de CSS/JS com a data do arquivo (?v=...): quando o arquivo muda, o navegador baixa o novo
    // em vez de usar a cópia antiga guardada (evita página "quebrada" depois de uma atualização).
    class Asset{
        public static function url($path){
            $file = dirname(__DIR__).str_replace("/", DIRECTORY_SEPARATOR, $path);
            return BASE_URL.$path.(is_file($file) ? "?v=".filemtime($file) : "");
        }
    }
?>
