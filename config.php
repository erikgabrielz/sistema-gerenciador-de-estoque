<?php
    // Fuso horário do sistema (PHP e MySQL usam o mesmo, ver system/Model.php)
    date_default_timezone_set("America/Sao_Paulo");

    define("ENVIRONMENT", "production");
    define("APP_NAME", "ManutençãoPro");

    //tables
    define("TABLES", ["Brand", "Category", "Extra", "Product", "Type", "Supplier"]);
    define("TABLES_PT", ["Marca", "Categoria", "Adicionais", "Modelo do celular", "Tipo", "Fornecedor"]);
    define("STOCK_COLUMNS", ["brand", "category", "extra", "product", "type", "supplier", "price", "quantity"]);

    //ordens de serviço (chave salva no banco => texto exibido)
    define("ORDER_STATUS", [
        "aguardando_aprovacao" => "Aguardando aprovação",
        "aberta" => "Aberta",
        "em_andamento" => "Em andamento",
        "concluida" => "Pronta p/ retirada",
        "entregue" => "Entregue",
        "cancelada" => "Cancelada"
    ]);

    // Como cada status aparece para o cliente na página de acompanhamento
    define("ORDER_STATUS_PUBLIC", [
        "aguardando_aprovacao" => "Orçamento aguardando sua aprovação",
        "aberta" => "Recebido na loja",
        "em_andamento" => "Em manutenção",
        "concluida" => "Pronto para retirada",
        "entregue" => "Entregue",
        "cancelada" => "Serviço cancelado"
    ]);

    // Status que contam como serviço finalizado (financeiro, lucro, bloqueio de edição)
    define("ORDER_FINISHED", ["concluida", "entregue"]);

    // Checklist de entrada do aparelho (chave => texto)
    define("CHECKLIST_ITEMS", [
        "liga" => "Liga",
        "tela" => "Tela / imagem",
        "touch" => "Touch",
        "camera_traseira" => "Câmera traseira",
        "camera_frontal" => "Câmera frontal",
        "alto_falante" => "Alto-falante",
        "microfone" => "Microfone",
        "carregamento" => "Carregamento",
        "botoes" => "Botões",
        "biometria" => "Biometria / Face ID",
        "wifi" => "Wi-Fi / Bluetooth",
        "sinal" => "Sinal / chip"
    ]);

    // Respostas possíveis de cada item do checklist
    define("CHECKLIST_OPTIONS", [
        "" => "Não testado",
        "ok" => "OK",
        "defeito" => "Com defeito"
    ]);
    DEFINE("CLIENT_IP", isset($_SERVER['HTTP_CLIENT_IP']) ? $_SERVER['HTTP_CLIENT_IP'] : (isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : $_SERVER['REMOTE_ADDR']));

    global $config;
    $config = array();

    if(ENVIRONMENT == 'development_1'){
        define("BASE_URL", "http://localhost");
        $config['dbname'] = 'warehouse';
        $config['host'] = 'localhost';
        $config['dbuser'] = 'root';
        $config['dbpass'] = '';
    }elseif(ENVIRONMENT == 'development_2'){
        define("BASE_URL", "http://localhost:8080");
        $config['dbname'] = 'warehouse';
        $config['host'] = 'localhost';
        $config['dbuser'] = 'root';
        $config['dbpass'] = '';
    }elseif(ENVIRONMENT == 'production'){
        // define("BASE_URL", "https://estoque.unaux.com");
        // $config['dbname'] = 'ezyro_38718018_warehouse';
        // $config['host'] = 'sql210.ezyro.com';
        // $config['dbuser'] = 'ezyro_38718018';
        // $config['dbpass'] = 'f7817e91ff';

        define("BASE_URL", "https://manutencaopro.unaux.com");
        $config['dbname'] = 'ezyro_43676578_manutencaopro';
        $config['host'] = 'sql200.ezyro.com';
        $config['dbuser'] = 'ezyro_43676578';
        $config['dbpass'] = '322f54fb1d2ddcb';
    }
?>