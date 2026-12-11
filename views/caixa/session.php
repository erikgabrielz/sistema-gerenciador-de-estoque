<?php
    require_once("views/header.php");
    $caixaTab = "historico";
    $caixaTitle = "Caixa #".(int) $session['id'];
    $caixaSubtitle = "Aberto em ".date("d/m/Y H:i", strtotime($session['opened_at']))." por ".htmlspecialchars($session['opened_by_name']).($session['closed_at'] ? " · fechado em ".date("d/m/Y H:i", strtotime($session['closed_at']))." por ".htmlspecialchars($session['closed_by_name']) : " · aberto");
    $caixaActions = '<button type="button" class="button button-secondary button-text no-print" onclick="window.print()">Imprimir</button>';
    require("views/caixa/top.php");
    $s = $summary;
    $expected = $session['expected'] ? json_decode($session['expected'], true) : null;
    $counted = $session['counted'] ? json_decode($session['counted'], true) : [];
?>
<div class="finance-grid">
    <article class="panel finance-orders">
        <h2>Conferência</h2>
        <div class="report-table">
            <table>
                <thead><tr><th>Forma</th><th>Sistema</th><th>Contado</th><th>Diferença</th></tr></thead>
                <tbody>
                    <?php foreach($s['methods'] as $key => $row): ?>
                        <?php
                            $system = $key == "dinheiro" ? ($expected['dinheiro'] ?? $s['expected_cash']) : round($row['in'] - $row['out'], 2);
                            if($system == 0 && !isset($counted[$key])) continue;
                            $diff = isset($counted[$key]) ? round($counted[$key] - $system, 2) : null;
                        ?>
                        <tr>
                            <td><?php echo $e($row['label']).($key == "dinheiro" ? " (gaveta)" : ""); ?></td>
                            <td><?php echo $money($system); ?></td>
                            <td><?php echo isset($counted[$key]) ? $money($counted[$key]) : "–"; ?></td>
                            <td class="<?php echo $diff === null ? "" : (abs($diff) < 0.005 ? "positive" : "negative"); ?>"><?php echo $diff === null ? "–" : (abs($diff) < 0.005 ? "ok" : ($diff > 0 ? "+ " : "− ").$money(abs($diff))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="details-muted">Gaveta: troco <?php echo $money($session['opening_cash']); ?> + dinheiro recebido <?php echo $money($s['methods']['dinheiro']['in']); ?> − despesas em dinheiro <?php echo $money($s['methods']['dinheiro']['out']); ?> + suprimentos <?php echo $money($s['supply']); ?> − sangrias <?php echo $money($s['withdraw']); ?>.</p>
        <?php if($session['notes']): ?><p><strong>Observação:</strong> <?php echo $e($session['notes']); ?></p><?php endif; ?>
    </article>

    <article class="panel finance-orders">
        <h2>Pagamentos (<?php echo count($s['payments']); ?>)</h2>
        <ul class="cash-list cash-statement">
            <?php foreach($s['payments'] as $p): ?>
                <li>
                    <div class="cash-desc"><strong><?php echo $p['source'] == "os" ? "O.S #".(int) $p['source_id'] : "Venda #".(int) $p['source_id']; ?></strong><small><?php echo date("H:i", strtotime($p['paid_at'])); ?> · <?php echo $e(Payment::METHODS[$p['method']]); ?> · <?php echo $e($p['user_name']); ?></small></div>
                    <div class="cash-amount positive"><?php echo $money($p['amount']); ?></div><div></div>
                </li>
            <?php endforeach; ?>
            <?php foreach($s['moves'] as $m): ?>
                <li>
                    <div class="cash-desc"><strong><?php echo ucfirst($e($m['type'])); ?></strong><small><?php echo date("H:i", strtotime($m['created'])); ?> · <?php echo $e($m['reason']); ?> · <?php echo $e($m['user_name']); ?></small></div>
                    <div class="cash-amount <?php echo $m['type'] == "sangria" ? "negative" : "positive"; ?>"><?php echo ($m['type'] == "sangria" ? "− " : "+ ").$money($m['amount']); ?></div><div></div>
                </li>
            <?php endforeach; ?>
        </ul>
    </article>
</div>
</section>
<?php require_once("views/footer.php"); ?>
