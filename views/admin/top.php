<?php
    require_once("views/header.php");
    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $e = function($v){ return htmlspecialchars((string) $v); };
    $csrf = '<input type="hidden" name="csrf_token" value="'.htmlspecialchars($csrfToken).'" />';
?>
<section class="container finance-page admin-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1>Administração</h1>
                <p class="subtitle-muted">Lojas, módulos, preços e faturas do <?php echo $e(APP_NAME); ?></p>
            </div>
        </div>
    </article>
    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?>"><div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div></article>
    <?php endif; ?>
    <nav class="report-tabs" aria-label="Administração">
        <a class="<?php echo $tab == "lojas" ? "active" : ""; ?>" href="/admin">Lojas</a>
        <a class="<?php echo $tab == "faturas" ? "active" : ""; ?>" href="/admin/faturas">Faturas</a>
        <a class="<?php echo $tab == "modulos" ? "active" : ""; ?>" href="/admin/modulos">Módulos e preços</a>
        <a class="<?php echo $tab == "avisos" ? "active" : ""; ?>" href="/admin/avisos">Avisos<?php echo !empty($unreadNotices) ? " <span class=\"chip-count notice-count\">".(int) $unreadNotices."</span>" : ""; ?></a>
        <a class="<?php echo $tab == "config" ? "active" : ""; ?>" href="/admin/configuracoes">Configurações</a>
        <a href="/catalogo">Catálogo padrão</a>
    </nav>
