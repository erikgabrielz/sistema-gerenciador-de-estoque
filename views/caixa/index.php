<?php
    require_once("views/header.php");
    $caixaTab = "dia";
    $caixaTitle = "Caixa do dia";
    $caixaSubtitle = $session ? "Aberto por ".htmlspecialchars($session['opened_by_name'])." em ".date("d/m/Y \à\s H:i", strtotime($session['opened_at'])) : "Fechado";
    require("views/caixa/top.php");
?>

<?php if(!$session): ?>
    <div class="finance-grid">
        <article class="panel caixa-open">
            <h2>Abrir o caixa</h2>
            <p class="details-muted">Conte o dinheiro que está na gaveta para começar o dia (o troco). Tudo o que for recebido até o fechamento entra na conferência.</p>
            <form method="POST" action="/caixa/abrir" class="caixa-form">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                <label class="label" for="opening">Dinheiro na gaveta agora</label>
                <input class="input money-field" id="opening" name="opening" inputmode="numeric" placeholder="R$ 0,00" value="<?php echo $last && $last['counted'] ? $money(max(0, (json_decode($last['counted'], true)['dinheiro'] ?? 0))) : ""; ?>" />
                <?php if($last): ?><small class="details-muted">Sugestão: o que foi contado no último fechamento.</small><?php endif; ?>
                <button class="button button-primary" type="submit">Abrir caixa</button>
            </form>
        </article>

        <article class="panel">
            <h2>Como funciona</h2>
            <ol class="steps">
                <li><strong>Abra</strong> o caixa de manhã com o troco da gaveta.</li>
                <li>Receba as O.S (botão <em>Entregar e receber</em>) e venda no <strong>PDV</strong>. Cada pagamento fica registrado com a forma.</li>
                <li>Tirou dinheiro da gaveta? Faça uma <strong>sangria</strong>. Colocou troco? <strong>Suprimento</strong>.</li>
                <li>No fim do dia, <strong>feche</strong>: conte a gaveta e o sistema mostra se bateu, sobrou ou faltou.</li>
            </ol>
            <?php if($last): ?>
                <p class="details-muted">Último fechamento: <?php echo date("d/m/Y H:i", strtotime($last['closed_at'])); ?> por <?php echo $e($last['closed_by_name']); ?> ·
                    diferença <strong class="<?php echo abs($last['difference']) < 0.005 ? "positive" : "negative"; ?>"><?php echo $money($last['difference']); ?></strong></p>
            <?php endif; ?>
        </article>
    </div>
<?php else: ?>
    <?php $s = $summary; ?>
    <article class="kpis">
        <div class="kpi">
            <span class="kpi-label">Troco inicial</span>
            <strong><?php echo $money($session['opening_cash']); ?></strong>
            <small>na abertura</small>
        </div>
        <div class="kpi kpi-green">
            <span class="kpi-label">Recebido hoje</span>
            <strong class="positive"><?php echo $money($s['total_in']); ?></strong>
            <small><?php echo count($s['payments']); ?> pagamento(s)</small>
        </div>
        <div class="kpi kpi-red">
            <span class="kpi-label">Sangrias / suprimentos</span>
            <strong><?php echo $money($s['withdraw']); ?></strong>
            <small>suprimentos: <?php echo $money($s['supply']); ?></small>
        </div>
        <div class="kpi kpi-purple">
            <span class="kpi-label">Dinheiro esperado na gaveta</span>
            <strong><?php echo $money($s['expected_cash']); ?></strong>
            <small>troco + dinheiro recebido − saídas</small>
        </div>
    </article>

    <div class="caixa-buttons no-print">
        <a class="button button-primary" href="/caixa/pdv">Vender (PDV)</a>
        <button type="button" class="button button-secondary" data-move="sangria">Sangria (tirar dinheiro)</button>
        <button type="button" class="button button-secondary" data-move="suprimento">Suprimento (colocar troco)</button>
        <button type="button" class="button button-danger" id="caixa-close">Fechar caixa</button>
    </div>

    <div class="finance-grid">
        <article class="panel">
            <h2>Por forma de pagamento</h2>
            <div class="finance-lines">
                <?php foreach($s['methods'] as $key => $row): ?>
                    <?php if($row['in'] == 0 && $row['out'] == 0 && $key != "dinheiro") continue; ?>
                    <div><span><?php echo $e($row['label']); ?> <small class="details-muted">(<?php echo $row['count']; ?>)</small></span><strong><?php echo $money($row['in'] - $row['out']); ?></strong></div>
                <?php endforeach; ?>
                <div class="total"><span>Total</span><strong><?php echo $money($s['total_in'] - $s['total_out']); ?></strong></div>
            </div>
        </article>

        <article class="panel">
            <h2>Gaveta (dinheiro)</h2>
            <div class="finance-lines">
                <div><span>Troco inicial</span><strong><?php echo $money($session['opening_cash']); ?></strong></div>
                <div><span>Recebido em dinheiro</span><strong class="positive">+ <?php echo $money($s['methods']['dinheiro']['in']); ?></strong></div>
                <?php if($s['methods']['dinheiro']['out'] > 0): ?><div><span>Despesas pagas em dinheiro</span><strong class="negative">− <?php echo $money($s['methods']['dinheiro']['out']); ?></strong></div><?php endif; ?>
                <div><span>Suprimentos</span><strong class="positive">+ <?php echo $money($s['supply']); ?></strong></div>
                <div><span>Sangrias</span><strong class="negative">− <?php echo $money($s['withdraw']); ?></strong></div>
                <div class="total"><span>Esperado na gaveta</span><strong><?php echo $money($s['expected_cash']); ?></strong></div>
            </div>
        </article>

        <article class="panel finance-orders">
            <h2>Movimento deste caixa</h2>
            <?php
                $rows = [];
                foreach($s['payments'] as $p){
                    $rows[] = ["time" => $p['paid_at'], "label" => $p['source'] == "os" ? "O.S #".$p['source_id'] : "Venda #".$p['source_id'], "link" => $p['source'] == "os" ? "openOrderDetails(".(int) $p['source_id'].")" : "", "href" => $p['source'] == "pdv" ? "/caixa/recibo/".(int) $p['source_id'] : "", "method" => Payment::METHODS[$p['method']].((int) $p['installments'] > 1 ? " ".$p['installments']."x" : ""), "user" => $p['user_name'], "amount" => (float) $p['amount']];
                }
                foreach($s['entries'] as $en){
                    $rows[] = ["time" => $en['created'], "label" => CashFlow::categoryLabel($en['kind'], $en['category']).($en['description'] ? " · ".$en['description'] : ""), "link" => "", "href" => "", "method" => Payment::METHODS[$en['method']] ?? $en['method'], "user" => "", "amount" => $en['kind'] == "entrada" ? (float) $en['amount'] : -(float) $en['amount']];
                }
                foreach($s['moves'] as $m){
                    $rows[] = ["time" => $m['created'], "label" => ucfirst($m['type']).($m['reason'] ? " · ".$m['reason'] : ""), "link" => "", "href" => "", "method" => "Dinheiro (gaveta)", "user" => $m['user_name'], "amount" => $m['type'] == "suprimento" ? (float) $m['amount'] : -(float) $m['amount']];
                }
                usort($rows, function($a, $b){ return strcmp($b['time'], $a['time']); });
            ?>
            <?php if(empty($rows)): ?>
                <p class="empty">Nada passou pelo caixa ainda.</p>
            <?php else: ?>
                <ul class="cash-list cash-statement">
                    <?php foreach($rows as $row): ?>
                        <li>
                            <div class="cash-desc">
                                <strong>
                                    <?php if($row['link']): ?><button type="button" class="link-button" onclick="<?php echo $row['link']; ?>"><?php echo $e($row['label']); ?></button>
                                    <?php elseif($row['href']): ?><a class="link-button" href="<?php echo $row['href']; ?>" target="_blank"><?php echo $e($row['label']); ?></a>
                                    <?php else: echo $e($row['label']); endif; ?>
                                </strong>
                                <small><?php echo date("H:i", strtotime($row['time'])); ?> · <?php echo $e($row['method']); ?><?php echo $row['user'] ? " · ".$e($row['user']) : ""; ?></small>
                            </div>
                            <div class="cash-amount <?php echo $row['amount'] < 0 ? "negative" : "positive"; ?>"><?php echo ($row['amount'] < 0 ? "− " : "+ ").$money(abs($row['amount'])); ?></div>
                            <div></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>
    </div>

    <script>
        const CAIXA = {
            csrf: <?php echo json_encode($csrfToken); ?>,
            expectedCash: <?php echo json_encode($s['expected_cash']); ?>,
            methods: <?php echo json_encode(array_map(function($r){ return ["label" => $r['label'], "total" => round($r['in'] - $r['out'], 2)]; }, $s['methods'])); ?>
        };
    </script>
<?php endif; ?>
</section>

<script src="<?php echo Asset::url("/assets/js/caixa.js"); ?>"></script>
<?php require_once("views/footer.php"); ?>
