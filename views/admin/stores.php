<?php require("views/admin/top.php");
    $paying = count(array_filter($stores, function($s){ foreach($s['modules'] as $m){ if($m['state'] == "ativo") return true; } return false; }));
    $trial = count(array_filter($stores, function($s){ foreach($s['modules'] as $m){ if($m['state'] == "teste") return true; } return false; }));
    $openTotal = array_sum(array_column($open, "total"));
    $short = ["estoque" => "Est", "financeiro" => "Fin", "whatsapp" => "WA", "acompanhamento" => "Acomp", "antivirus" => "Vírus"];
?>
    <article class="kpis admin-kpis">
        <div class="kpi"><span class="kpi-label">Lojas cadastradas</span><strong><?php echo count($stores); ?></strong><small><?php echo $trial; ?> em teste</small></div>
        <div class="kpi kpi-green"><span class="kpi-label">Lojas pagantes</span><strong><?php echo $paying; ?></strong><small>com módulo ativo</small></div>
        <div class="kpi kpi-purple"><span class="kpi-label">Receita mensal (MRR)</span><strong><?php echo $money($mrr); ?></strong><small>soma das mensalidades ativas</small></div>
        <div class="kpi kpi-red"><span class="kpi-label">Em aberto</span><strong><?php echo $money($openTotal); ?></strong><small><?php echo count($open); ?> fatura(s)</small></div>
    </article>

    <?php if(!$backup || strtotime($backup['date']) < strtotime("-2 days")): ?>
        <article class="cash-hint">
            <div><strong>Backup automático <?php echo $backup ? "atrasado (último em ".date("d/m/Y H:i", strtotime($backup['date'])).")" : "ainda não configurado"; ?></strong>
            <small>Agende o scripts/backup-diario.bat no Agendador de Tarefas do Windows (ou o cron na VPS). Veja Configurações.</small></div>
            <a class="button button-secondary" href="/admin/configuracoes">Ver como</a>
        </article>
    <?php endif; ?>

    <?php if(!empty($requests)): ?>
        <article class="cash-hint admin-requests">
            <div><strong><?php echo count($requests); ?> pedido(s) de módulo aguardando pagamento</strong>
            <small><?php foreach($requests as $i => $r): ?><?php echo $i ? " · " : ""; ?><a href="/admin/loja/<?php echo (int) $r['store_id']; ?>" style="color:#93c5fd"><?php echo $e($r['store_name']); ?>: <?php echo $e($r['module_name']); ?></a> (<?php echo date("d/m", strtotime($r['requested_at'])); ?>)<?php endforeach; ?></small></div>
        </article>
    <?php endif; ?>

    <?php if(!empty($swaps)): ?>
        <article class="cash-hint admin-requests">
            <div><strong><?php echo count($swaps); ?> pedido(s) de troca de computador do app de remoção de vírus</strong>
            <small><?php foreach($swaps as $i => $w): ?><?php echo $i ? " · " : ""; ?><a href="/admin/loja/<?php echo (int) $w['store_id']; ?>#app-antivirus" style="color:#93c5fd"><?php echo $e($w['store_name']); ?></a><?php echo $w['device_name'] ? " (".$e($w['device_name']).")" : ""; ?> em <?php echo date("d/m H:i", strtotime($w['requested_at'])); ?><?php endforeach; ?></small></div>
        </article>
    <?php endif; ?>

    <div class="finance-grid">
        <article class="panel finance-orders">
            <div class="report-table">
                <table class="admin-table">
                    <thead><tr><th>Loja</th><th>Dono</th><th>Módulos</th><th>Uso</th><th>Em aberto</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach($stores as $s): ?>
                            <tr>
                                <td><strong><?php echo $e($s['store_name'] ?: "(sem nome)"); ?></strong><small>#<?php echo (int) $s['id']; ?> · desde <?php echo $s['created'] ? date("d/m/Y", strtotime($s['created'])) : "–"; ?><?php echo (int) $s['status'] !== 1 ? " · <span class=\"negative\">bloqueada</span>" : ""; ?></small></td>
                                <td><?php echo $e($s['name']); ?><small><?php echo $e($s['email']); ?></small></td>
                                <td>
                                    <?php if((int) $s['level'] === 1): ?><span class="tag tag-ok">administrador</span>
                                    <?php else: foreach($s['modules'] as $key => $m): ?>
                                        <?php $cls = ["ativo" => "tag-ok", "cortesia" => "tag-ok", "teste" => "tag-warranty-ok", "bloqueado" => "tag-late", "teste_acabou" => "tag-late"][$m['state']] ?? ""; ?>
                                        <?php if($m['requested']): ?><span class="tag tag-warn" title="<?php echo $e($m['name']); ?> solicitado">+<?php echo $short[$key] ?? $key; ?>?</span><?php endif; ?><?php if($m['state'] != "inativo" && $m['state'] != "cancelado"): ?><span class="tag <?php echo $cls; ?>" title="<?php echo $e($m['name']." · ".$m['state']); ?>"><?php echo $short[$key] ?? $key; ?><?php echo $m['state'] == "teste" ? " ".$m['trial_days_left']."d" : ""; ?></span><?php endif; ?>
                                    <?php endforeach; endif; ?>
                                </td>
                                <td><?php echo (int) $s['orders']; ?> O.S<small><?php echo (int) $s['team']; ?> funcionário(s) · <?php echo $s['last_login'] ? "acesso ".date("d/m", strtotime($s['last_login'])) : "nunca entrou"; ?></small></td>
                                <td class="<?php echo $s['open_amount'] > 0 && $s['open_due'] < date("Y-m-d") ? "negative" : ""; ?>"><?php echo $s['open_amount'] > 0 ? $money($s['open_amount'])."<small>vence ".date("d/m", strtotime($s['open_due']))."</small>" : "–"; ?></td>
                                <td><a class="link-button" href="/admin/loja/<?php echo (int) $s['id']; ?>">abrir</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </div>
</section>
<?php require_once("views/footer.php"); ?>
