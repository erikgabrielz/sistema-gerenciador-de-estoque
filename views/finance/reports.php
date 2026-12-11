<?php
    require_once("views/header.php");

    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $e = function($v){ return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8"); };
    $percent = function($part, $total){ return $total > 0 ? round($part / $total * 100) : 0; };

    // Mantém o período ao trocar de relatório
    $query = $period == "personalizado" ? "?inicio=".$e($start)."&fim=".$e($end) : "?periodo=".$e($period);

    // Variação em relação ao período anterior
    $change = function($now, $before){
        if((float) $before == 0){
            return (float) $now > 0 ? ["novo", "up"] : ["–", ""];
        }
        $value = round(((float) $now - (float) $before) / abs((float) $before) * 100);
        return [($value > 0 ? "+" : "").$value."%", $value > 0 ? "up" : ($value < 0 ? "down" : "")];
    };

    // Lista com barra horizontal (rankings)
    $ranking = function($rows, $label, $value, $format, $extra = null) use ($e){
        if(empty($rows)){
            return '<p class="empty">Nada neste período.</p>';
        }
        $max = max(array_map(function($row) use ($value){ return (float) $row[$value]; }, $rows));
        $html = '<ol class="ranking">';
        foreach($rows as $row){
            $width = $max > 0 ? max(2, round((float) $row[$value] / $max * 100)) : 0;
            $html .= '<li><div class="ranking-text"><span>'.$e($row[$label]).'</span><strong>'.$format($row).'</strong></div>'
                .($extra ? '<small>'.$extra($row).'</small>' : '')
                .'<div class="ranking-bar"><span style="width:'.$width.'%"></span></div></li>';
        }
        return $html.'</ol>';
    };

    $months = ["", "jan", "fev", "mar", "abr", "mai", "jun", "jul", "ago", "set", "out", "nov", "dez"];
    $duration = function($minutes){
        if($minutes <= 0) return "–";
        if($minutes < 60) return round($minutes)." min";
        if($minutes < 60 * 24) return round($minutes / 60, 1)." h";
        return round($minutes / 60 / 24, 1)." dias";
    };
    $whatsapp = function($phone){
        $digits = preg_replace('/\D/', '', (string) $phone);
        if(strlen($digits) == 10 || strlen($digits) == 11) $digits = "55".$digits;
        return strlen($digits) >= 12 ? "https://wa.me/".$digits : "";
    };
?>

<section class="container finance-page report-page">
    <!-- Cabeçalho que só aparece na impressão / PDF -->
    <div class="print-only print-header">
        <strong><?php echo $e(Setting::get("store_name")); ?></strong>
        <span>Relatório: <?php echo $e($reports[$type]); ?> &middot; <?php echo $period == "personalizado" ? $e($periodLabel) : $e($periodLabel)." (".date("d/m/Y", strtotime($start))." a ".date("d/m/Y", strtotime($end)).")"; ?></span>
        <small>Gerado em <?php echo date("d/m/Y \à\s H:i"); ?></small>
    </div>

    <article class="title-container no-print">
        <div class="flex justify center title wrap">
            <div>
                <h1>Relatórios</h1>
                <p class="subtitle-muted"><?php echo $e($periodLabel); ?><?php echo $period != "personalizado" ? " · ".date("d/m/Y", strtotime($start)).($start != $end ? " a ".date("d/m/Y", strtotime($end)) : "") : ""; ?></p>
            </div>
            <div class="title-actions">
                <a class="button button-secondary button-text" href="/financeiro/caixa<?php echo $query; ?>">Fluxo de caixa</a>
                <a class="button button-secondary button-text" href="/financeiro<?php echo $query; ?>">Voltar ao financeiro</a>
                <button type="button" class="button button-primary button-text" onclick="window.print()">Imprimir / PDF</button>
            </div>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?> no-print">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <nav class="report-tabs no-print" aria-label="Tipo de relatório">
        <?php foreach($reports as $key => $label): ?>
            <a class="<?php echo $type == $key ? "active" : ""; ?>" href="/financeiro/relatorios/<?php echo $key.$query; ?>"><?php echo $label; ?></a>
        <?php endforeach; ?>
    </nav>

    <?php require("views/finance/branch_filter.php"); ?>

    <article class="finance-period no-print">
        <div class="status-filter flex wrap">
            <?php foreach($presets as $key => $preset): ?>
                <a class="chip <?php echo $period == $key ? "active" : ""; ?>" href="/financeiro/relatorios/<?php echo $type; ?>?periodo=<?php echo $key; ?>"><?php echo $preset[0]; ?></a>
            <?php endforeach; ?>
        </div>

        <form class="finance-dates" method="GET" action="/financeiro/relatorios/<?php echo $type; ?>">
            <input class="input input-date" type="date" name="inicio" value="<?php echo $e($start); ?>" max="<?php echo date("Y-m-d"); ?>" aria-label="Data inicial" />
            <span>até</span>
            <input class="input input-date" type="date" name="fim" value="<?php echo $e($end); ?>" max="<?php echo date("Y-m-d"); ?>" aria-label="Data final" />
            <button class="button button-secondary" type="submit">Aplicar</button>
        </form>
    </article>

<?php if($type == "faturamento"): ?>
    <?php
        $s = $totals['services']; $p = $previous['services'];
        $revenue = $s['revenue'] + $totals['sales']['value'];
        $revenueBefore = $p['revenue'] + $previous['sales']['value'];
        $cards = [
            ["Entradas", $money($revenue), $change($revenue, $revenueBefore), "serviços + vendas do estoque", "kpi-purple"],
            ["Lucro com serviços", $money($s['profit']), $change($s['profit'], $p['profit']), "margem de ".round($s['margin'])."%", "kpi-green"],
            ["Serviços concluídos", (int) $s['orders'], $change($s['orders'], $p['orders']), "ticket médio ".$money($s['ticket']), ""],
            ["Vendas do estoque", (int) $totals['sales']['sales'], $change($totals['sales']['value'], $previous['sales']['value']), $money($totals['sales']['value'])." (valor de custo)", ""]
        ];
    ?>
    <article class="kpis">
        <?php foreach($cards as $card): ?>
            <div class="kpi <?php echo $card[4]; ?>">
                <span class="kpi-label"><?php echo $card[0]; ?></span>
                <strong><?php echo $card[1]; ?></strong>
                <small><?php echo $card[3]; ?></small>
                <span class="trend <?php echo $card[2][1]; ?>" title="Comparado com <?php echo $e($previousLabel); ?>"><?php echo $card[2][0]; ?> <em>vs. período anterior</em></span>
            </div>
        <?php endforeach; ?>
    </article>

    <article class="panel">
        <div class="panel-header">
            <h2><?php echo $byMonth ? "Faturamento por mês" : "Faturamento por dia"; ?></h2>
            <div class="chart-legend"><span class="legend-revenue"></span>Faturamento <span class="legend-profit"></span>Lucro</div>
        </div>

        <?php $maxValue = max(1, max(array_map(function($row){ return $row['revenue'] + $row['sales_value']; }, $series))); ?>
        <?php $step = count($series) > 16 ? (int) ceil(count($series) / 12) : 1; $i = 0; ?>
        <div class="column-chart">
            <?php foreach($series as $key => $row): ?>
                <?php
                    $total = $row['revenue'] + $row['sales_value'];
                    $label = $byMonth ? $months[(int) substr($key, 5, 2)]."/".substr($key, 2, 2) : substr($key, 8, 2)."/".substr($key, 5, 2);
                    $tip = $label.": faturamento ".$money($total)." · lucro dos serviços ".$money($row['profit'])." · ".$row['orders']." serviço(s)";
                ?>
                <div class="column" title="<?php echo $e($tip); ?>">
                    <div class="column-bars">
                        <span class="bar-revenue" style="height: <?php echo round($total / $maxValue * 100, 1); ?>%"></span>
                        <span class="bar-profit" style="height: <?php echo round(max(0, $row['profit']) / $maxValue * 100, 1); ?>%"></span>
                    </div>
                    <small><?php echo $i++ % $step == 0 ? $label : "&nbsp;"; ?></small>
                </div>
            <?php endforeach; ?>
        </div>
    </article>

    <article class="panel">
        <h2>Detalhamento</h2>
        <div class="report-table">
            <table>
                <thead>
                    <tr><th><?php echo $byMonth ? "Mês" : "Dia"; ?></th><th>Serviços</th><th>Faturamento</th><th>Custo peças</th><th>Lucro</th><th>Vendas estoque</th><th>Entradas</th></tr>
                </thead>
                <tbody>
                    <?php foreach($series as $key => $row): ?>
                        <?php if($row['orders'] == 0 && $row['sales'] == 0) continue; ?>
                        <tr>
                            <td><?php echo $byMonth ? $months[(int) substr($key, 5, 2)]."/".substr($key, 0, 4) : date("d/m/Y", strtotime($key)); ?></td>
                            <td><?php echo $row['orders']; ?></td>
                            <td><?php echo $money($row['revenue']); ?></td>
                            <td class="negative"><?php echo $money($row['cost']); ?></td>
                            <td class="<?php echo $row['profit'] < 0 ? "negative" : "positive"; ?>"><?php echo $money($row['profit']); ?></td>
                            <td><?php echo $row['sales']; ?> &middot; <?php echo $money($row['sales_value']); ?></td>
                            <td><strong><?php echo $money($row['revenue'] + $row['sales_value']); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td>Total</td>
                        <td><?php echo (int) $s['orders']; ?></td>
                        <td><?php echo $money($s['revenue']); ?></td>
                        <td class="negative"><?php echo $money($s['cost']); ?></td>
                        <td class="<?php echo $s['profit'] < 0 ? "negative" : "positive"; ?>"><?php echo $money($s['profit']); ?></td>
                        <td><?php echo (int) $totals['sales']['sales']; ?> &middot; <?php echo $money($totals['sales']['value']); ?></td>
                        <td><strong><?php echo $money($revenue); ?></strong></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="details-muted">Período anterior usado na comparação: <?php echo $e($previousLabel); ?>. Vendas do estoque estão pelo valor cadastrado no estoque (custo).</p>
    </article>

<?php elseif($type == "servicos"): ?>
    <?php
        $opened = array_sum($byStatus);
        $i = $indicators;
    ?>
    <article class="kpis">
        <div class="kpi kpi-purple">
            <span class="kpi-label">O.S abertas no período</span>
            <strong><?php echo $opened; ?></strong>
            <small><?php echo $byStatus['cancelada']; ?> cancelada(s)</small>
        </div>
        <div class="kpi kpi-green">
            <span class="kpi-label">Concluídas no período</span>
            <strong><?php echo $i['finished']; ?></strong>
            <small>tempo médio de reparo: <?php echo $duration($i['avg_minutes']); ?></small>
        </div>
        <div class="kpi">
            <span class="kpi-label">Entregues no prazo</span>
            <strong><?php echo $i['with_deadline'] > 0 ? $percent($i['on_time'], $i['with_deadline'])."%" : "–"; ?></strong>
            <small><?php echo $i['on_time']; ?> de <?php echo $i['with_deadline']; ?> com prazo &middot; <?php echo $i['late_now']; ?> atrasada(s) agora</small>
        </div>
        <div class="kpi">
            <span class="kpi-label">Orçamentos aprovados</span>
            <strong><?php echo ($i['approved'] + $i['refused']) > 0 ? $percent($i['approved'], $i['approved'] + $i['refused'])."%" : "–"; ?></strong>
            <small><?php echo $i['approved']; ?> aprovado(s) &middot; <?php echo $i['refused']; ?> recusado(s)</small>
        </div>
    </article>

    <div class="finance-grid">
        <article class="panel">
            <h2>Situação das O.S abertas no período</h2>
            <?php if($opened == 0): ?>
                <p class="empty">Nenhuma O.S aberta neste período.</p>
            <?php else: ?>
                <div class="status-bars">
                    <?php foreach(ORDER_STATUS as $key => $label): ?>
                        <div class="status-line">
                            <span><?php echo $e($label); ?></span>
                            <div class="ranking-bar"><span class="status-<?php echo $key; ?>" style="width: <?php echo $percent($byStatus[$key], $opened); ?>%"></span></div>
                            <strong><?php echo $byStatus[$key]; ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>

        <article class="panel">
            <h2>Aparelhos mais atendidos</h2>
            <?php echo $ranking($topModels, "model", "total", function($row){ return $row['total']." O.S"; }, function($row) use ($money){ return "faturado ".$money($row['revenue']); }); ?>
        </article>

        <article class="panel finance-orders">
            <h2>Serviços mais feitos</h2>
            <?php echo $ranking($topServices, "service", "total", function($row){ return $row['total']."x"; }, function($row) use ($money){ return "faturado ".$money($row['revenue'])." · lucro ".$money($row['profit']); }); ?>
            <p class="details-muted">Agrupado pelo texto do campo "Serviço a ser realizado". Escrever sempre do mesmo jeito (ex.: "Troca de tela") deixa este ranking mais preciso.</p>
        </article>

        <?php $t = $technicians; ?>
        <?php if(count($t['rows']) > 1 || (count($t['rows']) == 1 && (int) $t['rows'][0]['finished'] > 0)): ?>
        <article class="panel finance-orders">
            <h2>Por técnico</h2>
            <div class="report-table">
                <table>
                    <thead>
                        <tr><th>Técnico</th><th>Concluídas</th><th>Faturado</th><th>Lucro</th><th>Tempo médio</th><th>No prazo</th><th>Retornos</th><th>Em aberto agora</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach($t['rows'] as $row): ?>
                            <tr>
                                <td><strong><?php echo $e($row['name']); ?></strong> <small class="details-muted"><?php echo Access::ROLES[$row['role']] ?? ""; ?><?php echo (int) $row['status'] !== 1 ? " · desativado" : ""; ?></small></td>
                                <td><?php echo (int) $row['finished']; ?></td>
                                <td><?php echo $money($row['revenue']); ?></td>
                                <td class="<?php echo $row['profit'] < 0 ? "negative" : "positive"; ?>"><?php echo $money($row['profit']); ?></td>
                                <td><?php echo (int) $row['finished'] > 0 ? $duration($row['avg_minutes']) : "–"; ?></td>
                                <td><?php echo (int) $row['with_deadline'] > 0 ? $percent($row['on_time'], $row['with_deadline'])."%" : "–"; ?></td>
                                <td class="<?php echo (int) $row['returns'] > 0 ? "negative" : ""; ?>"><?php echo (int) $row['returns']; ?></td>
                                <td><?php echo (int) $row['open_now']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if((int) $t['unassigned']['finished'] > 0): ?>
                <p class="details-muted"><?php echo (int) $t['unassigned']['finished']; ?> O.S concluída(s) sem técnico definido (<?php echo $money($t['unassigned']['revenue']); ?>). Escolha o técnico responsável na O.S para elas entrarem aqui.</p>
            <?php endif; ?>
            <p class="details-muted">"Retornos" conta os aparelhos que voltaram no período por garantia de um serviço feito por esse técnico.</p>
        </article>
        <?php endif; ?>

        <?php $w = $warranty; ?>
        <article class="panel finance-orders warranty-report">
            <div class="panel-header">
                <h2>Retornos em garantia</h2>
                <span class="details-muted"><?php echo $w['active']; ?> aparelho(s) na garantia agora</span>
            </div>

            <div class="warranty-kpis">
                <div>
                    <span>Retornos no período</span>
                    <strong><?php echo $w['total']; ?></strong>
                    <small><?php echo $w['delivered'] > 0 ? "taxa de retorno ".round($w['total'] / $w['delivered'] * 100, 1)."% (".$w['delivered']." entregue(s))" : "nenhum aparelho entregue no período"; ?></small>
                </div>
                <div>
                    <span>Cobertos pela garantia</span>
                    <strong class="positive"><?php echo $w['covered']; ?></strong>
                    <small>custo em peças <?php echo $money($w['covered_cost']); ?></small>
                </div>
                <div>
                    <span>Não cobertos</span>
                    <strong><?php echo $w['denied'] + $w['expired']; ?></strong>
                    <small><?php echo $w['expired']; ?> com garantia vencida &middot; <?php echo $w['analysis']; ?> em análise</small>
                </div>
                <div>
                    <span>Voltaram em média</span>
                    <strong><?php echo $w['avg_days'] !== null ? round($w['avg_days'])." dias" : "–"; ?></strong>
                    <small>depois da entrega</small>
                </div>
            </div>

            <?php if($w['total'] > 0): ?>
                <div class="finance-grid warranty-grid">
                    <div>
                        <h3>Serviços que mais voltaram</h3>
                        <?php echo $ranking($warrantyServices, "service", "total", function($row){ return $row['total']."x"; }, function($row){ return $row['covered']." coberto(s) pela garantia"; }); ?>
                    </div>
                    <div>
                        <h3>Motivos de garantia negada</h3>
                        <?php echo $ranking($warrantyReasons, "reason", "total", function($row){ return $row['total']."x"; }); ?>
                    </div>
                </div>
                <p class="details-muted">Serviço que volta muito pode indicar peça de baixa qualidade ou fornecedor ruim. O custo dos retornos cobertos já está descontado no lucro do financeiro.</p>
            <?php else: ?>
                <p class="empty">Nenhum retorno em garantia neste período. 👍</p>
            <?php endif; ?>
        </article>
    </div>

<?php elseif($type == "estoque"): ?>
    <article class="kpis">
        <div class="kpi kpi-purple">
            <span class="kpi-label">Valor investido em estoque</span>
            <strong><?php echo $money($summary['value']); ?></strong>
            <small><?php echo (int) $summary['units']; ?> unidade(s) em <?php echo (int) $summary['items']; ?> item(ns)</small>
        </div>
        <div class="kpi kpi-green">
            <span class="kpi-label">Peças usadas em serviços</span>
            <strong><?php echo array_sum(array_column($topParts, "quantity")); ?></strong>
            <small>custo <?php echo $money(array_sum(array_column($topParts, "cost"))); ?> (top 10)</small>
        </div>
        <div class="kpi">
            <span class="kpi-label">Estoque baixo</span>
            <strong><?php echo (int) $summary['low']; ?></strong>
            <small>com <?php echo $lowLimit; ?> unidade(s) ou menos</small>
        </div>
        <div class="kpi">
            <span class="kpi-label">Esgotados</span>
            <strong><?php echo (int) $summary['out_of_stock']; ?></strong>
            <small><?php echo count($idle); ?> item(ns) parado(s) há 90+ dias</small>
        </div>
    </article>

    <div class="finance-grid">
        <article class="panel">
            <h2>Peças mais usadas nas O.S</h2>
            <?php echo $ranking($topParts, "description", "quantity", function($row){ return $row['quantity']." un."; }, function($row) use ($money){ return "custo ".$money($row['cost']).($row['from_stock'] ? "" : " · comprada fora do estoque"); }); ?>
        </article>

        <article class="panel">
            <h2>Mais vendidos no balcão</h2>
            <?php echo $ranking($topSold, "item", "quantity", function($row){ return $row['quantity']." un."; }, function($row) use ($money){ return $money($row['value']); }); ?>
            <p class="details-muted">Vendas feitas pelo botão "Vender" do estoque. Vendas antigas, de antes desta atualização, não aparecem aqui.</p>
        </article>

        <article class="panel finance-orders">
            <div class="panel-header">
                <h2>Sugestão de reposição</h2>
                <a class="label-link no-print" href="/?filtro=low">Ver no estoque &rarr;</a>
            </div>
            <?php if(empty($restock)): ?>
                <p class="empty">Nenhum item com estoque baixo. 👍</p>
            <?php else: ?>
                <div class="report-table">
                    <table>
                        <thead><tr><th>Item</th><th>Marca</th><th>Em estoque</th><th>Saíram no período</th><th>Custo unit.</th></tr></thead>
                        <tbody>
                            <?php foreach($restock as $row): ?>
                                <tr class="<?php echo $row['quantity'] <= 0 ? "row-out" : ""; ?>">
                                    <td><?php echo $e($row['item']); ?></td>
                                    <td><?php echo $e($row['brand']); ?></td>
                                    <td><strong><?php echo (int) $row['quantity']; ?></strong><?php echo $row['quantity'] <= 0 ? ' <span class="tag tag-late">esgotado</span>' : ""; ?></td>
                                    <td><?php echo (int) $row['used']; ?></td>
                                    <td><?php echo $money($row['price']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="details-muted">Ordenado pelo que mais saiu no período: repor primeiro os do topo.</p>
            <?php endif; ?>
        </article>

        <article class="panel finance-orders">
            <h2>Estoque parado (sem saída há 90 dias)</h2>
            <?php if(empty($idle)): ?>
                <p class="empty">Nenhum item parado.</p>
            <?php else: ?>
                <div class="report-table">
                    <table>
                        <thead><tr><th>Item</th><th>Marca</th><th>Quantidade</th><th>Custo unit.</th><th>Valor parado</th></tr></thead>
                        <tbody>
                            <?php foreach($idle as $row): ?>
                                <tr>
                                    <td><?php echo $e($row['item']); ?></td>
                                    <td><?php echo $e($row['brand']); ?></td>
                                    <td><?php echo (int) $row['quantity']; ?></td>
                                    <td><?php echo $money($row['price']); ?></td>
                                    <td><strong><?php echo $money($row['value']); ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot><tr><td colspan="4">Total parado</td><td><strong><?php echo $money(array_sum(array_column($idle, "value"))); ?></strong></td></tr></tfoot>
                    </table>
                </div>
                <p class="details-muted">Itens que não foram usados em O.S nem vendidos nos últimos 90 dias. Vale fazer promoção ou parar de comprar.</p>
            <?php endif; ?>
        </article>
    </div>

<?php elseif($type == "clientes"): ?>
    <article class="kpis">
        <div class="kpi kpi-purple">
            <span class="kpi-label">Clientes atendidos</span>
            <strong><?php echo $summary['served']; ?></strong>
            <small>com O.S aberta no período</small>
        </div>
        <div class="kpi kpi-green">
            <span class="kpi-label">Voltaram</span>
            <strong><?php echo $summary['served'] > 0 ? $percent($summary['returning'], $summary['served'])."%" : "–"; ?></strong>
            <small><?php echo $summary['returning']; ?> já tinham feito serviço antes</small>
        </div>
        <div class="kpi">
            <span class="kpi-label">Clientes novos</span>
            <strong><?php echo $summary['new']; ?></strong>
            <small>cadastrados no período</small>
        </div>
        <div class="kpi">
            <span class="kpi-label">Total de clientes</span>
            <strong><?php echo $summary['total']; ?></strong>
            <small>cadastrados no sistema</small>
        </div>
    </article>

    <div class="finance-grid">
        <article class="panel finance-orders">
            <h2>Clientes que mais gastaram</h2>
            <?php if(empty($topClients)): ?>
                <p class="empty">Nenhum serviço concluído neste período.</p>
            <?php else: ?>
                <div class="report-table">
                    <table>
                        <thead><tr><th>#</th><th>Cliente</th><th>Telefone</th><th>Serviços</th><th>Total gasto</th><th>Último</th></tr></thead>
                        <tbody>
                            <?php foreach($topClients as $n => $row): ?>
                                <tr>
                                    <td><?php echo $n + 1; ?></td>
                                    <td><button type="button" class="link-button" onclick="openClientDetails(<?php echo (int) $row['id']; ?>)"><?php echo $e($row['name']); ?></button></td>
                                    <td><?php echo $e($row['phone']); ?></td>
                                    <td><?php echo (int) $row['orders']; ?></td>
                                    <td><strong><?php echo $money($row['revenue']); ?></strong></td>
                                    <td><?php echo date("d/m/Y", strtotime($row['last_order'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </article>

        <article class="panel finance-orders">
            <h2>Clientes que não voltam há mais de 6 meses</h2>
            <?php if(empty($inactive)): ?>
                <p class="empty">Nenhum cliente sumido. 👍</p>
            <?php else: ?>
                <div class="report-table">
                    <table>
                        <thead><tr><th>Cliente</th><th>Telefone</th><th>Serviços</th><th>Já gastou</th><th>Última O.S</th><th class="no-print"></th></tr></thead>
                        <tbody>
                            <?php foreach($inactive as $row): ?>
                                <?php $link = $whatsapp($row['phone']); ?>
                                <tr>
                                    <td><?php echo $e($row['name']); ?></td>
                                    <td><?php echo $e($row['phone']); ?></td>
                                    <td><?php echo (int) $row['orders']; ?></td>
                                    <td><?php echo $money($row['revenue']); ?></td>
                                    <td><?php echo date("d/m/Y", strtotime($row['last_order'])); ?></td>
                                    <td class="no-print"><?php if($link): ?><a class="details-link" href="<?php echo $e($link); ?>" target="_blank" rel="noopener">Chamar no WhatsApp</a><?php endif; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="details-muted">Não depende do período escolhido. Uma mensagem oferecendo revisão ou película costuma trazer o cliente de volta.</p>
            <?php endif; ?>
        </article>
    </div>
<?php endif; ?>
</section>

<?php
    require_once("views/footer.php");
?>
