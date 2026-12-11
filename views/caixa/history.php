<?php
    require_once("views/header.php");
    $caixaTab = "historico";
    $caixaTitle = "Fechamentos de caixa";
    require("views/caixa/top.php");
?>
<div class="finance-grid">
    <article class="panel finance-orders">
        <?php if(empty($sessions)): ?>
            <p class="empty">Nenhum caixa aberto ainda.</p>
        <?php else: ?>
            <div class="report-table">
                <table>
                    <thead><tr><th>Caixa</th><th>Abertura</th><th>Fechamento</th><th>Troco inicial</th><th>Diferença</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach($sessions as $s): ?>
                            <tr>
                                <td>#<?php echo (int) $s['id']; ?></td>
                                <td><?php echo date("d/m/Y H:i", strtotime($s['opened_at'])); ?><br><small class="details-muted"><?php echo $e($s['opened_by_name']); ?></small></td>
                                <td><?php echo $s['closed_at'] ? date("d/m/Y H:i", strtotime($s['closed_at']))."<br><small class=\"details-muted\">".$e($s['closed_by_name'])."</small>" : "<span class=\"tag tag-ok\">aberto</span>"; ?></td>
                                <td><?php echo $money($s['opening_cash']); ?></td>
                                <td class="<?php echo $s['difference'] === null ? "" : (abs($s['difference']) < 0.005 ? "positive" : "negative"); ?>"><?php echo $s['difference'] === null ? "–" : (abs($s['difference']) < 0.005 ? "bateu" : ($s['difference'] > 0 ? "sobra " : "falta ").$money(abs($s['difference']))); ?></td>
                                <td><a class="link-button" href="/caixa/sessao/<?php echo (int) $s['id']; ?>">ver</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>
</div>
</section>
<?php require_once("views/footer.php"); ?>
