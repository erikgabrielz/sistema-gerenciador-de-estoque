<?php
    require_once("views/header.php");

    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $e = function($v){ return htmlspecialchars((string) $v); };

    $services = $statistics['orders'];
    $sales = $statistics['sales'];
    $stockStats = $statistics['stock'];

    $revenue = (float) $services['total_price'] + (float) $sales['total_price'];
?>

<section class="container finance-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1>Financeiro</h1>
                <p class="subtitle-muted"><?php echo $e($periodLabel); ?><?php echo $period != "personalizado" ? " · ".date("d/m/Y", strtotime($start)).($start != $end ? " a ".date("d/m/Y", strtotime($end)) : "") : ""; ?></p>
            </div>
            <a class="button button-primary button-text" href="/financeiro/caixa<?php echo $period == "personalizado" ? "?inicio=".$e($start)."&fim=".$e($end) : "?periodo=".$e($period); ?>">Fluxo de caixa</a>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message']) && $_SESSION['message']['status'] == "success"): ?>
        <article id="home-msg" class="alert-msg success">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php elseif(isset($_SESSION['message']) && !empty($_SESSION['message']) && $_SESSION['message']['status'] == "error"): ?>
        <article id="home-msg" class="alert-msg error">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <?php $tabQuery = $period == "personalizado" ? "?inicio=".$start."&fim=".$end : "?periodo=".$period; ?>
    <nav class="report-tabs" aria-label="Financeiro">
        <a class="active" href="/financeiro<?php echo $e($tabQuery); ?>">Visão geral</a>
        <a href="/financeiro/caixa<?php echo $e($tabQuery); ?>">Fluxo de caixa</a>
        <a href="/financeiro/relatorios<?php echo $e($tabQuery); ?>">Relatórios</a>
    </nav>

    <?php require("views/finance/branch_filter.php"); ?>

    <!-- Período -->
    <article class="finance-period">
        <div class="status-filter flex wrap">
            <?php foreach($presets as $key => $preset): ?>
                <a class="chip <?php echo $period == $key ? "active" : ""; ?>" href="/financeiro?periodo=<?php echo $key; ?>"><?php echo $preset[0]; ?></a>
            <?php endforeach; ?>
        </div>

        <form class="finance-dates" method="GET" action="/financeiro">
            <input class="input input-date" type="date" name="inicio" value="<?php echo $e($start); ?>" max="<?php echo date("Y-m-d"); ?>" aria-label="Data inicial" />
            <span>até</span>
            <input class="input input-date" type="date" name="fim" value="<?php echo $e($end); ?>" max="<?php echo date("Y-m-d"); ?>" aria-label="Data final" />
            <button class="button button-secondary" type="submit">Aplicar</button>
        </form>
    </article>

    <!-- Resumo do período -->
    <article class="kpis">
        <div class="kpi kpi-purple">
            <span class="kpi-label">Entradas no período</span>
            <strong><?php echo $money($revenue); ?></strong>
            <small>serviços + vendas do estoque</small>
        </div>
        <div class="kpi kpi-green">
            <span class="kpi-label">Lucro com serviços</span>
            <strong class="<?php echo $services['total_profit'] < 0 ? "negative" : ""; ?>"><?php echo $money($services['total_profit']); ?></strong>
            <small>valor cobrado − custo das peças</small>
        </div>
        <div class="kpi">
            <span class="kpi-label">Serviços concluídos</span>
            <strong><?php echo (int) $services['total_orders']; ?></strong>
            <small>ticket médio <?php echo $money($services['total_orders'] > 0 ? $services['total_price'] / $services['total_orders'] : 0); ?></small>
        </div>
        <div class="kpi">
            <span class="kpi-label">Vendas do estoque</span>
            <strong><?php echo (int) $sales['total_sales']; ?></strong>
            <small><?php echo $money($sales['total_price']); ?> vendidos</small>
        </div>
    </article>

    <div class="finance-grid">
        <article class="panel">
            <h2>Serviços</h2>
            <div class="finance-lines">
                <div><span>Faturamento</span><strong><?php echo $money($services['total_price']); ?></strong></div>
                <div><span>Custo das peças</span><strong class="negative">− <?php echo $money($services['total_cost']); ?></strong></div>
                <div class="total"><span>Lucro</span><strong class="<?php echo $services['total_profit'] < 0 ? "negative" : "positive"; ?>"><?php echo $money($services['total_profit']); ?></strong></div>
            </div>
            <?php if($services['total_price'] > 0): ?>
                <?php $margin = round($services['total_profit'] / $services['total_price'] * 100); ?>
                <div class="margin-bar" title="Margem de lucro dos serviços">
                    <span style="width: <?php echo max(0, min(100, $margin)); ?>%"></span>
                </div>
                <p class="details-muted">Margem de lucro: <strong><?php echo $margin; ?>%</strong></p>
            <?php endif; ?>
        </article>

        <article class="panel">
            <h2>Estoque agora</h2>
            <div class="finance-lines">
                <div><span>Unidades em estoque</span><strong><?php echo (int) $stockStats['total_quantity']; ?></strong></div>
                <div><span>Valor investido</span><strong><?php echo $money($stockStats['total_price']); ?></strong></div>
            </div>
            <p class="details-muted">O estoque não depende do período: mostra a situação de hoje.</p>
            <a class="label-link" href="/">Ver estoque &rarr;</a>
        </article>

        <article class="panel finance-orders">
            <div class="panel-header">
                <h2>Serviços concluídos no período</h2>
                <span class="details-muted"><?php echo count($finished); ?><?php echo count($finished) >= 50 ? "+" : ""; ?></span>
            </div>

            <?php if(empty($finished)): ?>
                <p class="empty">Nenhum serviço concluído neste período.</p>
            <?php else: ?>
                <div class="finance-table">
                    <div class="finance-row finance-head">
                        <span>O.S</span><span>Cliente / aparelho</span><span>Concluída</span><span>Cobrado</span><span>Lucro</span>
                    </div>
                    <?php foreach($finished as $item): ?>
                        <?php $profit = $item['price'] - $item['parts_cost']; ?>
                        <button type="button" class="finance-row" onclick="openOrderDetails(<?php echo (int) $item['id']; ?>)">
                            <span>#<?php echo (int) $item['id']; ?></span>
                            <span class="finance-client"><strong><?php echo $e($item['name']); ?></strong><small><?php echo $e($item['model']); ?></small></span>
                            <span><?php echo date("d/m", strtotime($item['finished_at'])); ?></span>
                            <span><?php echo $money($item['price']); ?></span>
                            <span class="<?php echo $profit < 0 ? "negative" : "positive"; ?>"><?php echo $money($profit); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>
    </div>
</section>

<?php
    require_once("views/footer.php");
?>
