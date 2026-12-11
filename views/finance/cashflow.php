<?php
    require_once("views/header.php");

    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $signed = function($v) use ($money){ return ($v < 0 ? "− " : "").$money(abs($v)); };
    $e = function($v){ return htmlspecialchars((string) $v); };
    $short = function($d){ return date("d/m", strtotime($d)); };
    $query = $period == "personalizado" ? "?inicio=".$start."&fim=".$end : "?periodo=".$period;
    $months = [1 => "jan", "fev", "mar", "abr", "mai", "jun", "jul", "ago", "set", "out", "nov", "dez"];
    $today = date("Y-m-d");

    // Gráfico: por dia até 2 meses, depois por mês
    $byMonth = count($series) > 62;
    $chart = [];
    foreach($series as $day => $row){
        $key = $byMonth ? substr($day, 0, 7) : $day;
        if(!isset($chart[$key])) $chart[$key] = ["in" => 0, "out" => 0, "balance" => 0];
        $chart[$key]['in'] += $row['in'];
        $chart[$key]['out'] += $row['out'];
        $chart[$key]['balance'] = $row['balance'];
    }
    $maxFlow = max(1, max(array_map(function($r){ return max($r['in'], $r['out']); }, $chart)));
?>

<section class="container finance-page cash-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1>Fluxo de caixa</h1>
                <p class="subtitle-muted"><?php echo $e($periodLabel); ?> · <?php echo date("d/m/Y", strtotime($start)).($start != $end ? " a ".date("d/m/Y", strtotime($end)) : ""); ?></p>
            </div>
            <div class="title-actions no-print">
                <button type="button" class="button button-secondary button-text cash-new" data-kind="saida">− Saída</button>
                <button type="button" class="button button-primary button-text cash-new" data-kind="entrada">+ Entrada</button>
            </div>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?> no-print">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <nav class="report-tabs no-print" aria-label="Financeiro">
        <a href="/financeiro<?php echo $e($query); ?>">Visão geral</a>
        <a class="active" href="/financeiro/caixa<?php echo $e($query); ?>">Fluxo de caixa</a>
        <a href="/financeiro/relatorios<?php echo $e($query); ?>">Relatórios</a>
    </nav>

    <?php require("views/finance/branch_filter.php"); ?>

    <article class="finance-period no-print">
        <div class="status-filter flex wrap">
            <?php foreach($presets as $key => $preset): ?>
                <a class="chip <?php echo $period == $key ? "active" : ""; ?>" href="/financeiro/caixa?periodo=<?php echo $key; ?>"><?php echo $preset[0]; ?></a>
            <?php endforeach; ?>
        </div>

        <form class="finance-dates" method="GET" action="/financeiro/caixa">
            <input class="input input-date" type="date" name="inicio" value="<?php echo $e($start); ?>" max="<?php echo $today; ?>" aria-label="Data inicial" />
            <span>até</span>
            <input class="input input-date" type="date" name="fim" value="<?php echo $e($end); ?>" max="<?php echo $today; ?>" aria-label="Data final" />
            <button class="button button-secondary" type="submit">Aplicar</button>
        </form>
    </article>

    <?php if(!$coversCompany): ?>
        <article class="cash-hint no-print">
            <div>
                <strong>Vendo uma filial</strong>
                <small>O saldo começa do zero porque o saldo inicial é da empresa toda. Entradas, saídas e resultado são só desta filial; despesas lançadas como "Geral (empresa)" aparecem só no consolidado.</small>
            </div>
        </article>
    <?php elseif($openingSetting['date'] === ""): ?>
        <article class="cash-hint no-print">
            <div>
                <strong>Informe quanto tem hoje no caixa e na conta</strong>
                <small>Sem o saldo inicial, o sistema começa do zero e o "saldo" vira só a soma das entradas menos as saídas desde o início.</small>
            </div>
            <button type="button" class="button button-secondary" id="cash-opening-open">Informar saldo inicial</button>
        </article>
    <?php endif; ?>

    <article class="kpis">
        <div class="kpi">
            <span class="kpi-label">Saldo no início</span>
            <strong class="<?php echo $opening < 0 ? "negative" : ""; ?>"><?php echo $signed($opening); ?></strong>
            <small>em <?php echo date("d/m/Y", strtotime($start)); ?></small>
        </div>
        <div class="kpi kpi-green">
            <span class="kpi-label">Entradas</span>
            <strong class="positive"><?php echo $money($totals['in']); ?></strong>
            <small><?php echo count(array_filter($movements, function($r){ return $r['kind'] == "entrada"; })); ?> lançamento(s)</small>
        </div>
        <div class="kpi kpi-red">
            <span class="kpi-label">Saídas</span>
            <strong class="negative"><?php echo $money($totals['out']); ?></strong>
            <small><?php echo count(array_filter($movements, function($r){ return $r['kind'] == "saida"; })); ?> lançamento(s)</small>
        </div>
        <div class="kpi kpi-purple">
            <span class="kpi-label">Saldo no fim</span>
            <strong class="<?php echo $totals['closing'] < 0 ? "negative" : ""; ?>"><?php echo $signed($totals['closing']); ?></strong>
            <small>resultado do período: <span class="<?php echo $totals['result'] < 0 ? "negative" : "positive"; ?>"><?php echo ($totals['result'] >= 0 ? "+ " : "").$signed($totals['result']); ?></span></small>
        </div>
    </article>

    <div class="finance-grid">
    <article class="panel finance-orders">
        <div class="panel-header">
            <h2><?php echo $byMonth ? "Entradas e saídas por mês" : "Entradas e saídas por dia"; ?></h2>
            <div class="chart-legend"><span class="legend-in"></span>Entradas <span class="legend-out"></span>Saídas <span class="legend-balance"></span>Saldo</div>
        </div>

        <?php
            $balances = array_column($chart, "balance");
            $minB = min(0, min($balances)); $maxB = max(1, max($balances));
            $n = count($chart); $i = 0; $points = [];
            $step = $n > 16 ? (int) ceil($n / 12) : 1;
        ?>
        <div class="cash-chart">
            <div class="column-chart">
                <?php foreach($chart as $key => $row): ?>
                    <?php
                        $label = $byMonth ? $months[(int) substr($key, 5, 2)]."/".substr($key, 2, 2) : substr($key, 8, 2)."/".substr($key, 5, 2);
                        $points[] = round(($i + .5) / $n * 1000, 1).",".round(100 - ($row['balance'] - $minB) / ($maxB - $minB) * 96 - 2, 1);
                    ?>
                    <div class="column" title="<?php echo $e($label.": entradas ".$money($row['in'])." · saídas ".$money($row['out'])." · saldo ".$signed($row['balance'])); ?>">
                        <div class="column-bars cash-bars">
                            <span class="bar-in" style="height: <?php echo round($row['in'] / $maxFlow * 100, 1); ?>%"></span>
                            <span class="bar-out" style="height: <?php echo round($row['out'] / $maxFlow * 100, 1); ?>%"></span>
                        </div>
                        <small><?php echo $i++ % $step == 0 ? $label : "&nbsp;"; ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
            <svg class="cash-line" viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">
                <polyline points="<?php echo implode(" ", $points); ?>" />
            </svg>
        </div>
    </article>
    </div>

    <div class="finance-grid">
        <!-- Contas em aberto -->
        <article class="panel cash-pending">
            <div class="panel-header">
                <h2>Contas a pagar e a receber</h2>
                <span class="details-muted">próximos 60 dias</span>
            </div>

            <div class="cash-pending-totals">
                <div><span>A pagar</span><strong class="negative"><?php echo $money($pendingTotals['saida']['amount']); ?></strong>
                    <?php if($pendingTotals['saida']['late'] > 0): ?><small class="negative"><?php echo $pendingTotals['saida']['late']; ?> vencida(s) · <?php echo $money($pendingTotals['saida']['late_amount']); ?></small><?php endif; ?></div>
                <div><span>A receber</span><strong class="positive"><?php echo $money($pendingTotals['entrada']['amount'] + $pendingTotals['ready_amount']); ?></strong>
                    <?php if($pendingTotals['ready_amount'] > 0): ?><small><?php echo $money($pendingTotals['ready_amount']); ?> em O.S (prontas ou fiado)</small><?php endif; ?></div>
            </div>

            <?php if(empty($pending['manual']) && empty($pending['ready'])): ?>
                <p class="empty">Nada em aberto. Lance aluguel, contas e compras a prazo como saída <strong>sem marcar "já foi pago"</strong> para acompanhar aqui.</p>
            <?php else: ?>
                <ul class="cash-list">
                    <?php foreach($pending['manual'] as $row): ?>
                        <?php $late = $row['due_date'] < $today; $isToday = $row['due_date'] == $today; ?>
                        <li class="<?php echo $late ? "late" : ""; ?>">
                            <div class="cash-date <?php echo $late ? "negative" : ""; ?>"><?php echo $isToday ? "Hoje" : $short($row['due_date']); ?><small><?php echo $late ? "vencida" : "vence"; ?></small></div>
                            <div class="cash-desc">
                                <strong><?php echo $e(CashFlow::categoryLabel($row['kind'], $row['category'])); ?></strong>
                                <small><?php echo $e($row['description']); ?></small>
                            </div>
                            <div class="cash-amount <?php echo $row['kind'] == "entrada" ? "positive" : "negative"; ?>"><?php echo ($row['kind'] == "entrada" ? "+ " : "− ").$money($row['amount']); ?></div>
                            <div class="cash-actions no-print">
                                <button type="button" class="button button-secondary cash-pay" data-id="<?php echo (int) $row['id']; ?>" data-kind="<?php echo $e($row['kind']); ?>" data-text="<?php echo $e(CashFlow::categoryLabel($row['kind'], $row['category']).($row['description'] !== "" ? " · ".$row['description'] : "")." · ".$money($row['amount'])); ?>"><?php echo $row['kind'] == "entrada" ? "Recebi" : "Paguei"; ?></button>
                                <button type="button" class="icon-button cash-edit" data-entry="<?php echo $e(json_encode($row)); ?>" title="Editar" aria-label="Editar"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    <?php $readyCount = count($pending['ready']); ?>
                    <?php foreach(array_slice($pending['ready'], 0, 5) as $row): ?>
                        <li class="ready">
                            <div class="cash-date <?php echo $row['status'] == "entregue" ? "negative" : ""; ?>"><?php echo $row['finished_at'] ? $short($row['finished_at']) : "–"; ?><small><?php echo $row['status'] == "entregue" ? "entregue" : "pronta"; ?></small></div>
                            <div class="cash-desc">
                                <strong><button type="button" class="link-button" onclick="openOrderDetails(<?php echo (int) $row['id']; ?>)">O.S #<?php echo (int) $row['id']; ?></button> · <?php echo $e($row['name']); ?></strong>
                                <small><?php echo $row['status'] == "entregue" ? "Entregue com valor em aberto (cliente ficou devendo)" : "Recebe ao entregar"; ?></small>
                            </div>
                            <div class="cash-amount positive">+ <?php echo $money($row['price']); ?></div>
                            <div class="cash-actions"></div>
                        </li>
                    <?php endforeach; ?>
                    <?php if($readyCount > 5): ?>
                        <li class="cash-more"><a href="/servicos?status=concluida">+ <?php echo $readyCount - 5; ?> O.S prontas esperando retirada &rarr;</a></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
        </article>

        <!-- Projeção e categorias -->
        <article class="panel">
            <h2>Próximos 30 dias</h2>
            <div class="finance-lines">
                <div><span>Saldo hoje</span><strong class="<?php echo $projection['today'] < 0 ? "negative" : ""; ?>"><?php echo $signed($projection['today']); ?></strong></div>
                <div><span>A receber (lançado)</span><strong class="positive">+ <?php echo $money($projection['in']); ?></strong></div>
                <div><span>A pagar (lançado)</span><strong class="negative">− <?php echo $money($projection['out']); ?></strong></div>
                <div class="total"><span>Saldo previsto</span><strong class="<?php echo $projection['end'] < 0 ? "negative" : "positive"; ?>"><?php echo $signed($projection['end']); ?></strong></div>
            </div>
            <?php if($projection['ready'] > 0): ?>
                <p class="details-muted">Mais <?php echo $money($projection['ready']); ?> em O.S prontas, quando os clientes retirarem.</p>
            <?php endif; ?>
            <?php if($projection['end'] < 0): ?>
                <p class="cash-warning">Atenção: com as contas lançadas, o caixa fica negativo nos próximos 30 dias.</p>
            <?php endif; ?>

            <h3 class="panel-subtitle">Para onde foi o dinheiro</h3>
            <?php if(empty($categories['saida'])): ?>
                <p class="empty">Nenhuma saída no período.</p>
            <?php else: ?>
                <div class="status-bars">
                    <?php foreach($categories['saida'] as $label => $value): ?>
                        <div class="status-line">
                            <span><?php echo $e($label); ?></span>
                            <div class="ranking-bar"><span class="bar-out-fill" style="width: <?php echo round($value / max(1, $totals['out']) * 100); ?>%"></span></div>
                            <strong><?php echo $money($value); ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <h3 class="panel-subtitle">De onde veio</h3>
            <?php if(empty($categories['entrada'])): ?>
                <p class="empty">Nenhuma entrada no período.</p>
            <?php else: ?>
                <div class="status-bars">
                    <?php foreach($categories['entrada'] as $label => $value): ?>
                        <div class="status-line">
                            <span><?php echo $e($label); ?></span>
                            <div class="ranking-bar"><span class="bar-in-fill" style="width: <?php echo round($value / max(1, $totals['in']) * 100); ?>%"></span></div>
                            <strong><?php echo $money($value); ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>

        <!-- Extrato -->
        <article class="panel finance-orders">
            <div class="panel-header">
                <h2>Extrato do período</h2>
                <div class="status-filter flex wrap no-print" id="cash-filter">
                    <button type="button" class="chip active" data-filter="">Tudo</button>
                    <button type="button" class="chip" data-filter="entrada">Entradas</button>
                    <button type="button" class="chip" data-filter="saida">Saídas</button>
                    <button type="button" class="chip" data-filter="manual">Só lançamentos manuais</button>
                </div>
            </div>

            <?php if(empty($movements)): ?>
                <p class="empty">Nada entrou nem saiu neste período.</p>
            <?php else: ?>
                <ul class="cash-list cash-statement">
                    <?php $lastDay = ""; ?>
                    <?php foreach($movements as $row): ?>
                        <?php if($row['day'] !== $lastDay): $lastDay = $row['day']; $dayRow = $series[$row['day']] ?? null; ?>
                            <li class="cash-day" data-day>
                                <span><?php echo $row['day'] == $today ? "Hoje" : date("d/m/Y", strtotime($row['day'])); ?></span>
                                <?php if($dayRow): ?><small>saldo no fim do dia: <?php echo $signed($dayRow['balance']); ?></small><?php endif; ?>
                            </li>
                        <?php endif; ?>
                        <li data-kind="<?php echo $row['kind']; ?>" data-source="<?php echo $row['source']; ?>">
                            <div class="cash-desc">
                                <strong><?php echo $e($row['label']); ?></strong>
                                <small>
                                    <?php if(in_array($row['source'], ["os", "os_antiga"])): ?>
                                        <button type="button" class="link-button" onclick="openOrderDetails(<?php echo (int) $row['id']; ?>)"><?php echo $e($row['description']); ?></button>
                                    <?php elseif($row['source'] == "pdv"): ?>
                                        <a class="link-button" href="/caixa/recibo/<?php echo (int) $row['id']; ?>" target="_blank"><?php echo $e($row['description']); ?></a>
                                    <?php else: ?>
                                        <?php echo $e($row['description']); ?>
                                    <?php endif; ?>
                                    <?php echo $row['method'] ? " · ".$e(CashFlow::METHODS[$row['method']] ?? $row['method']) : ""; ?>
                                </small>
                            </div>
                            <div class="cash-amount <?php echo $row['kind'] == "entrada" ? "positive" : "negative"; ?>"><?php echo ($row['kind'] == "entrada" ? "+ " : "− ").$money($row['amount']); ?></div>
                            <div class="cash-actions no-print">
                                <?php if($row['source'] == "manual"): ?>
                                    <?php $entry = (new CashFlow())->get($row['id']); ?>
                                    <button type="button" class="icon-button cash-edit" data-entry="<?php echo $e(json_encode($entry)); ?>" title="Editar" aria-label="Editar"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></button>
                                <?php else: ?>
                                    <span class="tag" title="Lançado automaticamente">auto</span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p class="details-muted">Entram sozinhos: os pagamentos das O.S (sinal, entrega e restante), as vendas do PDV, a taxa da maquininha de cada pagamento (Configurações &gt; Pagamentos e taxas) e as O.S antigas pelo valor na entrega. Peças usadas nas O.S não contam de novo.</p>
        </article>
    </div>

    <div class="finance-grid no-print">
    <article class="panel finance-orders">
        <div class="panel-header">
            <h2>Saldo inicial</h2>
            <span class="details-muted"><?php echo $openingSetting['date'] ? $signed((float) $openingSetting['value'])." em ".date("d/m/Y", strtotime($openingSetting['date'])) : "não informado"; ?></span>
        </div>
        <p class="details-muted">Quanto havia no caixa e na conta da loja em uma data. Daí para frente o sistema soma as entradas e tira as saídas.</p>
        <button type="button" class="button button-secondary cash-opening-button" id="cash-opening-open2"><?php echo $openingSetting['date'] ? "Alterar saldo inicial" : "Informar saldo inicial"; ?></button>
    </article>
    </div>
</section>

<script>
    const CASH = {
        csrf: <?php echo json_encode($csrfToken); ?>,
        back: <?php echo json_encode($query); ?>,
        today: <?php echo json_encode($today); ?>,
        categories: <?php echo json_encode(CashFlow::CATEGORIES); ?>,
        methods: <?php echo json_encode(CashFlow::METHODS); ?>,
        opening: <?php echo json_encode($openingSetting); ?>,
        branches: <?php echo json_encode(count($branches) > 1 ? array_map(function($b){ return ["id" => (int) $b['id'], "name" => $b['name']]; }, $branches) : []); ?>,
        currentBranch: <?php echo (int) Branch::current(); ?>
    };
</script>
<script src="<?php echo Asset::url("/assets/js/cashflow.js"); ?>"></script>

<?php
    require_once("views/footer.php");
?>
