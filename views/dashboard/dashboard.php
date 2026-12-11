<?php
    require_once("views/header.php");

    $e = function($v){ return htmlspecialchars((string) $v); };
    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $firstName = explode(" ", trim(isset($_SESSION['name']) ? $_SESSION['name'] : ""))[0];
    $hour = (int) date("H");
    $greeting = $hour < 5 ? "Boa noite" : ($hour < 12 ? "Bom dia" : ($hour < 18 ? "Boa tarde" : "Boa noite"));
    $months = ["01" => "Jan", "02" => "Fev", "03" => "Mar", "04" => "Abr", "05" => "Mai", "06" => "Jun", "07" => "Jul", "08" => "Ago", "09" => "Set", "10" => "Out", "11" => "Nov", "12" => "Dez"];

    // Escala do gráfico
    $chartMax = max(1, max(array_map(function($m){ return (float) $m['total_price']; }, $chart)));
?>

<section class="container dashboard">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1><?php echo $greeting.($firstName ? ", ".$e($firstName) : ""); ?>!</h1>
                <p class="subtitle"><?php echo $e(Setting::get("store_name")); ?> &middot; <?php echo date("d/m/Y"); ?></p>
            </div>
            <div class="quick-actions flex wrap">
                <a class="button button-text button-primary" href="/servicos/newOrder">+ Nova O.S</a>
                <a class="button button-text button-secondary" href="/clientes/add">+ Cliente</a>
                <?php if(Access::can("estoque_editar")){ ?><?php if(Module::has("estoque")){ ?><a class="button button-text button-secondary" href="/home/add">+ Estoque</a><?php }else{ ?><span class="button button-text button-secondary button-locked" aria-disabled="true" title="Módulo Estoque e PDV não está ativo">+ Estoque 🔒</span><?php } ?><?php } ?>
            </div>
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

    <!-- Indicadores das O.S -->
    <article class="kpis">
        <a class="kpi" href="/servicos?status=em_andamento">
            <span class="kpi-label">Em andamento</span>
            <strong><?php echo $counts['in_progress']; ?></strong>
            <small><?php echo $counts['due_today']; ?> com entrega hoje</small>
        </a>
        <a class="kpi kpi-green" href="/servicos?status=concluida">
            <span class="kpi-label">Prontas p/ retirada</span>
            <strong><?php echo $counts['ready']; ?></strong>
            <small>avise o cliente pelo WhatsApp</small>
        </a>
        <a class="kpi <?php echo $counts['late'] > 0 ? "kpi-red" : ""; ?>" href="/servicos?status=late">
            <span class="kpi-label">Atrasadas</span>
            <strong><?php echo $counts['late']; ?></strong>
            <small>passaram do prazo</small>
        </a>
        <a class="kpi kpi-purple" href="/servicos?status=aguardando_aprovacao">
            <span class="kpi-label">Aguardando aprovação</span>
            <strong><?php echo $counts['waiting']; ?></strong>
            <small>orçamentos enviados</small>
        </a>
    </article>

    <div class="dashboard-grid">
        <!-- Mês atual (valores: só quem vê o financeiro) -->
        <?php if(Access::can("financeiro")){ ?>
        <article class="panel">
            <h2>Este mês</h2>
            <div class="month-numbers">
                <div>
                    <span>Serviços concluídos</span>
                    <strong><?php echo (int) $month_services['total_orders']; ?></strong>
                </div>
                <div>
                    <span>Faturamento serviços</span>
                    <strong><?php echo $money($month_services['total_price']); ?></strong>
                </div>
                <div>
                    <span>Lucro serviços</span>
                    <strong class="positive"><?php echo $money($month_services['total_profit']); ?></strong>
                </div>
                <div>
                    <span>Vendas do estoque</span>
                    <strong><?php echo $money(!empty($month_sales['total_price']) ? $month_sales['total_price'] : 0); ?></strong>
                </div>
            </div>

            <h3 class="panel-subtitle">Últimos 6 meses</h3>
            <div class="chart" role="img" aria-label="Faturamento e lucro dos serviços nos últimos 6 meses">
                <?php foreach($chart as $month => $row): ?>
                    <?php
                        $priceHeight = round((float) $row['total_price'] / $chartMax * 100);
                        $profitHeight = round(max(0, (float) $row['total_profit']) / $chartMax * 100);
                    ?>
                    <div class="chart-col" title="<?php echo $months[substr($month, 5, 2)]."/".substr($month, 0, 4).": faturamento ".$money($row['total_price']).", lucro ".$money($row['total_profit']).", ".$row['total_orders']." serviço(s)"; ?>">
                        <div class="chart-bars">
                            <span class="bar bar-price" style="height: <?php echo $priceHeight; ?>%"></span>
                            <span class="bar bar-profit" style="height: <?php echo $profitHeight; ?>%"></span>
                        </div>
                        <small><?php echo $months[substr($month, 5, 2)]; ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="chart-legend">
                <span><i class="dot dot-price"></i> Faturamento</span>
                <span><i class="dot dot-profit"></i> Lucro</span>
            </div>
        </article>
        <?php } ?>

        <!-- Prontas para retirada -->
        <article class="panel">
            <div class="panel-header">
                <h2>Prontas para retirada</h2>
                <a href="/servicos?status=concluida">ver todas</a>
            </div>
            <?php if(empty($ready)): ?>
                <p class="empty">Nenhum aparelho esperando retirada.</p>
            <?php else: foreach($ready as $item): ?>
                <a class="row" href="/servicos/imprimir/<?php echo $item['id']; ?>">
                    <div>
                        <strong>#<?php echo $item['id']; ?> &middot; <?php echo $e($item['model']); ?></strong>
                        <span><?php echo $e($item['name']); ?></span>
                    </div>
                    <div class="row-right">
                        <strong><?php echo $money($item['price']); ?></strong>
                        <span>pronta há <?php echo max(0, (int) floor((time() - strtotime($item['finished_at'])) / 86400)); ?> dia(s)</span>
                    </div>
                </a>
            <?php endforeach; endif; ?>
        </article>

        <!-- Atrasadas -->
        <article class="panel">
            <div class="panel-header">
                <h2>Atrasadas</h2>
                <a href="/servicos?status=late">ver todas</a>
            </div>
            <?php if(empty($late)): ?>
                <p class="empty">Tudo dentro do prazo. 👏</p>
            <?php else: foreach($late as $item): ?>
                <a class="row" href="/servicos/edit/<?php echo $item['id']; ?>">
                    <div>
                        <strong>#<?php echo $item['id']; ?> &middot; <?php echo $e($item['model']); ?></strong>
                        <span><?php echo $e($item['name']); ?> &middot; <?php echo ORDER_STATUS[$item['status']]; ?></span>
                    </div>
                    <div class="row-right">
                        <strong class="negative">prazo <?php echo date("d/m", strtotime($item['deadline'])); ?></strong>
                        <span><?php echo (int) floor((strtotime(date("Y-m-d")) - strtotime($item['deadline'])) / 86400); ?> dia(s) de atraso</span>
                    </div>
                </a>
            <?php endforeach; endif; ?>
        </article>

        <!-- Aguardando aprovação -->
        <article class="panel">
            <div class="panel-header">
                <h2>Aguardando aprovação</h2>
                <a href="/servicos?status=aguardando_aprovacao">ver todas</a>
            </div>
            <?php if(empty($waiting)): ?>
                <p class="empty">Nenhum orçamento pendente.</p>
            <?php else: foreach($waiting as $item): ?>
                <a class="row" href="/servicos?status=aguardando_aprovacao">
                    <div>
                        <strong>#<?php echo $item['id']; ?> &middot; <?php echo $e($item['model']); ?></strong>
                        <span><?php echo $e($item['name']); ?></span>
                    </div>
                    <div class="row-right">
                        <strong><?php echo $money($item['price']); ?></strong>
                        <span>desde <?php echo date("d/m", strtotime($item['created_at'])); ?></span>
                    </div>
                </a>
            <?php endforeach; endif; ?>
        </article>

        <!-- Estoque baixo -->
        <article class="panel">
            <div class="panel-header">
                <h2>Estoque baixo</h2>
                <a href="/?filtro=low">ver estoque</a>
            </div>
            <?php if(empty($low_stock)): ?>
                <p class="empty">Nenhuma peça acabando.</p>
            <?php else: foreach($low_stock as $item): ?>
                <a class="row" href="/home/edit/<?php echo $item['id']; ?>">
                    <div>
                        <strong><?php echo $e($item['category']." ".$item['product']); ?></strong>
                        <span><?php echo $e($item['brand']); ?></span>
                    </div>
                    <div class="row-right">
                        <strong class="<?php echo $item['quantity'] == 0 ? "negative" : ""; ?>"><?php echo $item['quantity'] == 0 ? "esgotado" : $item['quantity']." un."; ?></strong>
                    </div>
                </a>
            <?php endforeach; ?>
                <?php if($low_stock_total > count($low_stock)): ?>
                    <p class="empty">+ <?php echo $low_stock_total - count($low_stock); ?> item(ns)</p>
                <?php endif; ?>
            <?php endif; ?>
        </article>
    </div>
</section>

<?php
    require_once("views/footer.php");
?>
