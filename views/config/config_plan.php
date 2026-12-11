<?php
    $settingsActive = "plano";
    require("views/config/top.php");
    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $e = function($v){ return htmlspecialchars((string) $v); };
    $stateLabel = [
        "ativo" => ["Ativo", "tag-ok"], "teste" => ["Em teste", "tag-warranty-ok"], "cortesia" => ["Cortesia", "tag-ok"],
        "bloqueado" => ["Bloqueado (fatura vencida)", "tag-late"], "teste_acabou" => ["Teste acabou", "tag-late"],
        "cancelado" => ["Cancelado", ""], "inativo" => ["Não contratado", ""]
    ];
    $monthly = 0;
    foreach($modules as $m){ if(in_array($m['state'], ["ativo", "bloqueado"])) $monthly += (float) $m['monthly_fee']; }
    $open = array_filter($invoices, function($i){ return $i['status'] == "aberta"; });
    $requested = array_filter($modules, function($m){ return $m['requested']; });
?>

<?php if($isAdmin): ?>
    <article class="settings-card"><p class="form-hint">Esta é a conta do administrador: todos os módulos ficam liberados sem cobrança. Os preços e as faturas das lojas ficam no <a href="/admin" style="color:#93c5fd">painel do administrador</a>.</p></article>
<?php endif; ?>

<?php if($overdue): ?>
    <article class="settings-card plan-alert">
        <h2>Fatura vencida</h2>
        <p class="form-hint">A fatura de <?php echo $money($overdue['total']); ?> venceu em <?php echo date("d/m/Y", strtotime($overdue['due_date'])); ?>. Os módulos pagos ficam bloqueados até a confirmação do pagamento. Suas O.S, clientes e dados continuam acessíveis.</p>
    </article>
<?php endif; ?>

<article class="settings-card">
    <div class="settings-card-header">
        <div>
            <h2>Seu plano</h2>
            <p class="form-hint">Grátis para sempre: ordens de serviço, clientes, equipe e cadastros. Os módulos abaixo são cobrados à parte, numa fatura única por mês.</p>
        </div>
        <div class="plan-total"><span>Mensalidade atual</span><strong><?php echo $money($monthly); ?></strong></div>
    </div>

    <div class="plan-modules">
        <?php foreach($modules as $key => $m): ?>
            <?php if(!(int) $m['active'] && !in_array($m['state'], ["ativo", "bloqueado", "cortesia"])) continue; ?>
            <div class="plan-module state-<?php echo $m['state']; ?>">
                <div class="plan-module-head">
                    <strong><?php echo $e($m['name']); ?></strong>
                    <span class="tag <?php echo $stateLabel[$m['state']][1]; ?>"><?php echo $stateLabel[$m['state']][0]; ?><?php echo $m['state'] == "teste" ? " · ".$m['trial_days_left']." dia(s)" : ""; ?></span>
                </div>
                <p><?php echo $e($m['description']); ?></p>
                <div class="plan-price">
                    <strong><?php echo $money($m['monthly_fee']); ?><small>/mês</small></strong>
                    <?php if((float) $m['setup_fee'] > 0 && !(int) $m['setup_charged']): ?><small>+ <?php echo $money($m['setup_fee']); ?> de ativação (uma vez)</small><?php endif; ?>
                </div>
                <?php if(!$isAdmin): ?>
                    <?php if($m['requested']): ?>
                        <div class="plan-request">
                            <span class="tag tag-warn">Solicitado em <?php echo date("d/m/Y", strtotime($m['requested_at'])); ?> · aguardando pagamento</span>
                            <?php if($m['quote_total'] > 0): ?><small>Valor a pagar: <strong><?php echo $money($m['quote_total']); ?></strong>. Depois da confirmação do pagamento o módulo é liberado.</small><?php endif; ?>
                            <form method="POST" action="/configuracoes/cancelarSolicitacao/<?php echo $e($key); ?>" onsubmit="return confirm('Cancelar o pedido de <?php echo $e(addslashes($m['name'])); ?>?')">
                                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                                <button class="button button-secondary" type="submit">Cancelar pedido</button>
                            </form>
                        </div>
                    <?php elseif(in_array($m['state'], ["teste", "teste_acabou", "cancelado", "inativo"]) && (int) $m['active']): ?>
                        <form method="POST" action="/configuracoes/solicitarModulo/<?php echo $e($key); ?>" onsubmit="return confirm('Solicitar <?php echo $e(addslashes($m['name'])); ?>?<?php echo $m['quote_total'] > 0 ? " Valor: ".$money($m['quote_total'])." (".((float) $m['setup_fee'] > 0 && !(int) $m['setup_charged'] ? "ativação + " : "")."mensalidade deste mês)." : ""; ?> O módulo é liberado depois da confirmação do pagamento.')">
                            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                            <button class="button button-primary" type="submit">Solicitar</button>
                        </form>
                    <?php elseif(in_array($m['state'], ["ativo", "bloqueado"])): ?>
                        <form method="POST" action="/configuracoes/cancelarModulo/<?php echo $e($key); ?>" onsubmit="return confirm('Cancelar <?php echo $e(addslashes($m['name'])); ?>? Ele deixa de funcionar agora e para de ser cobrado.')">
                            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                            <button class="button button-secondary" type="submit">Cancelar</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</article>

<?php if((!empty($open) || !empty($requested)) && !$isAdmin): ?>
    <article class="settings-card">
        <h2>Como pagar</h2>
        <?php if(!empty($requested)): ?>
            <p class="form-hint">Pedidos aguardando pagamento: <?php echo $e(implode(", ", array_map(function($m) use ($money){ return $m['name'].($m['quote_total'] > 0 ? " (".$money($m['quote_total']).")" : ""); }, $requested))); ?>. Pague e envie o comprovante: os módulos são liberados após a confirmação.</p>
        <?php endif; ?>
        <?php if($pay['pix']): ?>
            <div class="team-access-box"><div><span>Chave Pix</span><strong><?php echo $e($pay['pix']); ?></strong></div></div>
        <?php endif; ?>
        <p class="form-hint"><?php echo nl2br($e($pay['instructions'])); ?></p>
        <?php if($pay['whatsapp']): ?>
            <a class="button button-secondary" target="_blank" rel="noopener" href="https://wa.me/<?php echo preg_replace("/\D/", "", $pay['whatsapp']); ?>?text=<?php echo rawurlencode("Olá! Segue o comprovante ".(!empty($requested) ? "do pedido de ".implode(", ", array_column($requested, "name")) : "da fatura")." da loja ".Setting::get("store_name")."."); ?>">Enviar comprovante no WhatsApp</a>
        <?php endif; ?>
    </article>
<?php endif; ?>

<article class="settings-card">
    <h2>Faturas</h2>
    <?php if(empty($invoices)): ?>
        <p class="form-hint">Nenhuma fatura ainda.</p>
    <?php else: ?>
        <div class="report-table">
            <table>
                <thead><tr><th>Fatura</th><th>Referência</th><th>Vencimento</th><th>Valor</th><th>Situação</th></tr></thead>
                <tbody>
                    <?php foreach($invoices as $inv): ?>
                        <?php $late = $inv['status'] == "aberta" && $inv['due_date'] < date("Y-m-d"); ?>
                        <tr>
                            <td>#<?php echo (int) $inv['id']; ?></td>
                            <td><?php echo substr($inv['reference'], 5, 2)."/".substr($inv['reference'], 0, 4); ?></td>
                            <td class="<?php echo $late ? "negative" : ""; ?>"><?php echo date("d/m/Y", strtotime($inv['due_date'])); ?></td>
                            <td><?php echo $money($inv['total']); ?></td>
                            <td><?php echo $inv['status'] == "paga" ? "<span class=\"tag tag-ok\">paga</span>" : ($inv['status'] == "cancelada" ? "<span class=\"tag\">cancelada</span>" : "<span class=\"tag ".($late ? "tag-late" : "tag-warn")."\">".($late ? "vencida" : "em aberto")."</span>"); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</article>

<?php require("views/config/bottom.php"); ?>
