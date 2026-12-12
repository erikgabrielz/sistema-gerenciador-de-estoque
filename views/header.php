<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>

    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/variables.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/header.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/home.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/orders.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/config.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/add-items.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/database-magement.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/finance.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/dashboard.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/team.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/cashflow.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/caixa.css"); ?>">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/select2.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/media-queryes.css"); ?>">
    

    <link rel="shortcut icon" href="<?php echo BASE_URL; ?>/assets/media/tool.png" />

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:ital,wght@0,100..900;1,100..900&display=swap" rel="stylesheet">

    <noscript>Você precisa habilitar o JavaScript para acessar a página</noscript>
</head>

<body>
    <header class="flex">
        <nav class="container flex center justify wrap">
            <section>
                <?php $logged = isset($_SESSION['user-logged']) && !empty($_SESSION['user-logged']); ?>
                <a href="<?php echo $logged ? "/painel" : BASE_URL; ?>">
                    <article class="flex center" id="icon">
                        <img class="icon brand-logo" src="<?php echo $logged ? Setting::logoUrl() : BASE_URL."/assets/media/tool.png"; ?>" alt=""/>
                        <p><?php echo htmlspecialchars($logged ? Setting::get("store_name") : APP_NAME); ?></p>
                    </article>
                </a>
            </section>

            <section>
                <article class="flex center <?php echo $logged ? "app-menu" : ""; ?>" id="main-menu">
                    <?php if (isset($_SESSION['user-logged']) && !empty($_SESSION['user-logged'])): ?>
                        <?php
                            // Menu: caminho => [ícone, rótulo]
                            $menu = [
                                "/painel" => ["storage.png", "Painel", "Painel"],
                                "/" => ["home.png", "Estoque", "Estoque"],
                                "/servicos" => ["clipboard.png", "Serviços", "O.S"],
                                "/clientes" => ["client.png", "Clientes", "Clientes"],
                                "/caixa" => ["sell.png", "Caixa", "Caixa"],
                                "/financeiro" => ["money.png", "Financeiro", "Finanças"],
                                "/configuracoes" => ["config.png", "Configurações", "Ajustes"]
                            ];

                            // Técnico não vê o financeiro
                            if(!Access::can("financeiro")){
                                unset($menu["/financeiro"]);
                            }

                            $currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
                        ?>
                        <?php if(Branch::multiple()): ?>
                            <!-- Filial em que a pessoa está trabalhando -->
                            <form class="branch-switch" method="POST" action="/filiais/trocar" title="Filial de trabalho">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21V9l9-6 9 6v12"/><path d="M9 21v-7h6v7"/></svg>
                                <select name="branch" onchange="this.form.submit()" aria-label="Filial de trabalho">
                                    <?php foreach(Branch::accessible() as $headerBranch): ?>
                                        <option value="<?php echo (int) $headerBranch['id']; ?>" <?php echo (int) $headerBranch['id'] === Branch::current() ? "selected" : ""; ?>><?php echo htmlspecialchars($headerBranch['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        <?php endif; ?>
                        <?php
                            // Item de módulo não ativo: aparece, mas desabilitado
                            $menuModules = ["/" => ["estoque"], "/caixa" => ["financeiro", "estoque"], "/financeiro" => ["financeiro"]];
                        ?>
                        <?php foreach($menu as $path => $link): ?>
                            <?php
                                if(isset($menuModules[$path]) && !array_filter($menuModules[$path], ["Module", "has"])):
                                    $needed = implode(" ou ", array_map(function($k){ return Module::NAMES[$k]; }, $menuModules[$path]));
                            ?>
                                <span class="nav-link nav-locked" aria-disabled="true" title="<?php echo htmlspecialchars("Módulo ".$needed." não está ativo".(Access::can("plano") ? " · ative em Configurações > Plano e módulos" : "")); ?>">
                                    <img class="icon" src="<?php echo BASE_URL; ?>/assets/media/<?php echo $link[0]; ?>" alt=""/>
                                    <span class="nav-label"><?php echo $link[1]; ?></span><span class="nav-short"><?php echo $link[2]; ?></span>
                                    <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                                </span>
                            <?php continue; endif; ?>
                            <?php
                                // Cadastros auxiliares (/database) ficam dentro de Configurações
                                $active = $path == "/"
                                    ? ($currentPath == "/" || strpos($currentPath, "/home") === 0)
                                    : (strpos($currentPath, $path) === 0 || ($path == "/configuracoes" && strpos($currentPath, "/database") === 0));
                            ?>
                            <a class="nav-link <?php echo $active ? "active" : ""; ?>" href="<?php echo $path; ?>" title="<?php echo $link[1]; ?>">
                                <img class="icon" src="<?php echo BASE_URL; ?>/assets/media/<?php echo $link[0]; ?>" alt=""/>
                                <span class="nav-label"><?php echo $link[1]; ?></span><span class="nav-short"><?php echo $link[2]; ?></span>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <section>
                            <article>
                                <a href="/login"><button class="button">Entrar</button></a>
                            </article>
                        </section>
                    <?php endif; ?>
                </article>
            </section>
            <?php if($logged && (int) ($_SESSION['level'] ?? 0) === 1): ?>
                <?php $bellUnread = (new AdminNotice())->unread(); ?>
                <!-- Avisos da administração (sininho) -->
                <section class="admin-bell" id="admin-bell">
                    <button type="button" class="bell-button" id="bell-button" aria-haspopup="true" aria-expanded="false" title="Avisos da administração">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        <span class="bell-count" id="bell-count"<?php echo $bellUnread ? "" : " hidden"; ?>><?php echo $bellUnread > 99 ? "99+" : (int) $bellUnread; ?></span>
                    </button>
                    <div class="bell-panel" id="bell-panel" hidden>
                        <div class="bell-head">
                            <strong>Avisos</strong>
                            <a href="/admin/avisos">Ver todos</a>
                        </div>
                        <div class="bell-list" id="bell-list"><p class="bell-empty">Carregando...</p></div>
                        <div class="bell-foot" id="bell-foot" hidden>
                            <button type="button" class="bell-clear" id="bell-clear">
                                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/></svg>
                                Apagar todos
                            </button>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
        </nav>
    </header>
    <?php
        // Termos atualizados: o dono da loja precisa aceitar a versão nova (fica registrado com data, hora e IP)
        if(isset($_SESSION['user-logged']) && !empty($_SESSION['user-logged']) && Access::role() === "dono" && ($_SESSION['terms_ok'] ?? "") !== Legal::VERSION){
            $termsUser = (new User())->getById(Access::userId());
            if(($termsUser['terms_version'] ?? "") === Legal::VERSION){
                $_SESSION['terms_ok'] = Legal::VERSION;
            }elseif(strpos($_SERVER['REQUEST_URI'], "/termos") !== 0 && strpos($_SERVER['REQUEST_URI'], "/privacidade") !== 0){
                require("views/legal/accept.php");
            }
        }
    ?>
    <?php
        // Aviso da assinatura para o dono: fatura vencida ou teste acabando
        if(isset($_SESSION['user-logged']) && !empty($_SESSION['user-logged']) && Access::can("plano") && !Subscription::isAdminStore($_SESSION['id'])){
            $saas = new Subscription();
            $saasOverdue = $saas->overdue($_SESSION['id']);
            $saasEnding = array_filter($saas->storeModules($_SESSION['id']), function($m){ return $m['state'] == "teste" && $m['trial_days_left'] <= 3; });
            if($saasOverdue){
                echo '<div class="saas-banner danger">Fatura vencida em '.date("d/m/Y", strtotime($saasOverdue['due_date'])).': os módulos pagos estão bloqueados. <a href="/configuracoes/plano">Ver como pagar</a></div>';
            }elseif(!empty($saasEnding) && strpos($_SERVER['REQUEST_URI'], "/configuracoes/plano") === false){
                $first = reset($saasEnding);
                echo '<div class="saas-banner">Seu teste grátis termina '.($first['trial_days_left'] == 0 ? "hoje" : "em ".$first['trial_days_left']." dia(s)").'. <a href="/configuracoes/plano">Escolher os módulos</a></div>';
            }
        }
    ?>