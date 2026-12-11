<?php
    // Topo das telas do caixa: título, mensagens e abas. Defina $caixaTab e $caixaTitle antes.
    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $e = function($v){ return htmlspecialchars((string) $v); };
?>
<section class="container finance-page caixa-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1><?php echo $e($caixaTitle); ?></h1>
                <?php if(!empty($caixaSubtitle)): ?><p class="subtitle-muted"><?php echo $caixaSubtitle; ?></p><?php endif; ?>
            </div>
            <?php if(!empty($caixaActions)) echo $caixaActions; ?>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?> no-print">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <nav class="report-tabs no-print" aria-label="Caixa">
        <a class="<?php echo $caixaTab == "dia" ? "active" : ""; ?>" href="/caixa">Caixa do dia</a>
        <a class="<?php echo $caixaTab == "pdv" ? "active" : ""; ?>" href="/caixa/pdv">Vender (PDV)</a>
        <?php if(Access::can("financeiro")): ?>
            <a class="<?php echo $caixaTab == "historico" ? "active" : ""; ?>" href="/caixa/historico">Fechamentos</a>
        <?php endif; ?>
    </nav>
