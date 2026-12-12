<?php require("views/admin/top.php"); $s = $store; ?>
    <div class="finance-grid">
        <article class="panel">
            <h2><?php echo $e($s['store_name'] ?: "(sem nome)"); ?> <small class="details-muted">#<?php echo (int) $s['id']; ?></small></h2>
            <div class="finance-lines">
                <div><span>Dono</span><strong><?php echo $e($s['name']); ?></strong></div>
                <div><span>E-mail</span><strong><?php echo $e($s['email']); ?></strong></div>
                <div><span>Usuário</span><strong><?php echo $e($s['user']); ?></strong></div>
                <div><span>Telefone</span><strong><?php echo $e($s['store_phone'] ?: "–"); ?></strong></div>
                <div><span>Cadastro</span><strong><?php echo $s['created'] ? date("d/m/Y", strtotime($s['created'])) : "–"; ?></strong></div>
                <div><span>Último acesso</span><strong><?php echo $s['last_login'] ? date("d/m/Y H:i", strtotime($s['last_login'])) : "nunca"; ?></strong></div>
                <div><span>O.S cadastradas</span><strong><?php echo (int) $s['orders']; ?></strong></div>
            </div>
            <?php if((int) $s['level'] !== 1): ?>
                <form method="POST" action="/admin/acesso/<?php echo (int) $s['id']; ?>" onsubmit="return confirm('Tem certeza?')">
                    <?php echo $csrf; ?>
                    <?php if((int) $s['status'] === 1): ?>
                        <button class="button button-danger" type="submit">Bloquear acesso da loja</button>
                    <?php else: ?>
                        <input type="hidden" name="active" value="1" /><button class="button button-primary" type="submit">Liberar acesso da loja</button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
            <h3 class="panel-subtitle">Equipe</h3>
            <ul class="cash-list"><?php foreach($team as $m): ?><li style="grid-template-columns:1fr auto"><div class="cash-desc"><strong><?php echo $e($m['name']); ?></strong><small><?php echo $e($m['user']." · ".$m['email']); ?></small></div><span class="tag"><?php echo $m['store_id'] ? $e(Access::ROLES[$m['role']] ?? $m['role']) : "Dono"; ?></span></li><?php endforeach; ?></ul>
        </article>

        <article class="panel finance-orders">
            <div class="panel-header">
                <h2>Módulos desta empresa</h2>
                <span class="details-muted">toda mudança fica registrada e gera aviso</span>
            </div>
            <?php if((int) $s['level'] === 1): ?>
                <p class="details-muted">Conta do administrador: todos os módulos liberados.</p>
            <?php endif; ?>
            <div class="admin-modules">
                <?php foreach($modules as $key => $m): ?>
                    <?php
                        $on = in_array($m['state'], ["ativo", "cortesia", "teste"]);
                        $label = ["ativo" => "Ativo", "cortesia" => "Cortesia", "teste" => "Em teste até ".($m['trial_until'] ? date("d/m/Y", strtotime($m['trial_until'])) : ""), "teste_acabou" => "Teste acabou", "bloqueado" => "Bloqueado (fatura vencida)", "cancelado" => "Desativado", "inativo" => "Não contratado"][$m['state']] ?? $m['state'];
                    ?>
                    <div class="admin-module-card <?php echo $on ? "on" : "off"; ?>"<?php echo $key == "antivirus" ? ' id="app-antivirus"' : ""; ?>>
                        <div class="admin-module-head">
                            <strong><?php echo $e($m['name']); ?></strong>
                            <span class="tag <?php echo $on ? "tag-ok" : ($m['state'] == "bloqueado" || $m['state'] == "teste_acabou" ? "tag-late" : ""); ?>"><?php echo $e($label); ?></span>
                            <?php if($m['requested']): ?><span class="tag tag-warn">Solicitado</span><?php endif; ?>
                        </div>
                        <small class="details-muted"><?php echo $money($m['monthly_fee']); ?>/mês<?php echo $key == "filiais" ? " por filial extra" : ""; ?> · ativação <?php echo $money($m['setup_fee']); ?><?php echo (int) $m['setup_charged'] ? " (já cobrada)" : ""; ?></small>

                        <?php if($key == "antivirus"): ?>
                            <small class="details-muted">
                                <?php if(!empty($device['device_name'])): ?>
                                    Computador: <strong><?php echo $e($device['device_name']); ?></strong> desde <?php echo date("d/m/Y", strtotime($device['device_bound_at'])); ?><?php echo $device['device_last_used_at'] ? " · último uso ".date("d/m/Y H:i", strtotime($device['device_last_used_at'])) : ""; ?>
                                <?php else: ?>
                                    Nenhum computador vinculado ainda.
                                <?php endif; ?>
                                <?php $swap = Setting::get("antivirus_swap_requested", (int) $s['id']); ?>
                                <?php if($swap): ?><br><span class="tag tag-warn">Loja pediu troca de computador em <?php echo date("d/m H:i", strtotime($swap)); ?></span><?php endif; ?>
                            </small>
                            <?php if(!empty($device['device_name'])): ?>
                                <form method="POST" action="/admin/liberarComputador/<?php echo (int) $s['id']; ?>" class="admin-device-release" onsubmit="return confirm('Desvincular o computador <?php echo $e(addslashes($device['device_name'])); ?>? A loja poderá liberar o app em outro PC. A licença que já está nesse computador para de valer quando vencer (até 7 dias).')">
                                    <?php echo $csrf; ?>
                                    <button class="button <?php echo $swap ? "button-primary" : "button-secondary"; ?>" type="submit"><?php echo $swap ? "Liberar troca de computador" : "Desvincular computador"; ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if($swap): ?>
                                <form method="POST" action="/admin/recusarTroca/<?php echo (int) $s['id']; ?>" class="admin-device-release" onsubmit="return confirm('Recusar o pedido de troca? O computador atual continua vinculado.')">
                                    <?php echo $csrf; ?>
                                    <button class="button button-secondary" type="submit">Recusar pedido de troca</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if($m['requested'] && (int) $s['level'] !== 1): ?>
                            <div class="admin-request">
                                <strong>Pedido da loja em <?php echo date("d/m/Y H:i", strtotime($m['requested_at'])); ?></strong>
                                <small>Valor a receber: <?php echo $money($m['quote_total']); ?>. Aprove só depois de confirmar o pagamento: o módulo é ativado e a fatura já fica como paga.</small>
                                <div class="admin-module-actions">
                                    <form method="POST" action="/admin/modulo/<?php echo (int) $s['id']; ?>/<?php echo $e($key); ?>" onsubmit="return confirm('Confirmar o pagamento de <?php echo $money($m['quote_total']); ?> e ativar <?php echo $e(addslashes($m['name'])); ?>?')">
                                        <?php echo $csrf; ?><input type="hidden" name="status" value="approve" />
                                        <button class="button button-primary" type="submit">Aprovar (pagamento recebido)</button>
                                    </form>
                                    <form method="POST" action="/admin/modulo/<?php echo (int) $s['id']; ?>/<?php echo $e($key); ?>" onsubmit="return confirm('Recusar o pedido?')">
                                        <?php echo $csrf; ?><input type="hidden" name="status" value="deny" />
                                        <button class="button button-secondary" type="submit">Recusar</button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if((int) $s['level'] !== 1): ?>
                            <div class="admin-module-actions">
                                <?php if($m['requested']): ?>
                                <?php elseif(!$on): ?>
                                    <form method="POST" action="/admin/modulo/<?php echo (int) $s['id']; ?>/<?php echo $e($key); ?>" onsubmit="return confirm('Ativar <?php echo $e(addslashes($m['name'])); ?> para esta empresa e gerar a fatura?')">
                                        <?php echo $csrf; ?><input type="hidden" name="status" value="charge" />
                                        <button class="button button-primary" type="submit">Ativar</button>
                                    </form>
                                <?php else: ?>
                                    <form method="POST" action="/admin/modulo/<?php echo (int) $s['id']; ?>/<?php echo $e($key); ?>" onsubmit="return confirm('Desativar <?php echo $e(addslashes($m['name'])); ?> desta empresa?')">
                                        <?php echo $csrf; ?><input type="hidden" name="status" value="canceled" />
                                        <button class="button button-danger" type="submit">Desativar</button>
                                    </form>
                                <?php endif; ?>
                                <details class="admin-more">
                                    <summary>Mais opções</summary>
                                    <form method="POST" action="/admin/modulo/<?php echo (int) $s['id']; ?>/<?php echo $e($key); ?>" class="admin-inline">
                                        <?php echo $csrf; ?>
                                        <select class="input" name="status" onchange="this.form.querySelector('.until').hidden = this.value !== 'trial'">
                                            <option value="active">Ativar sem gerar fatura</option>
                                            <option value="free">Cortesia (grátis)</option>
                                            <option value="trial">Teste até...</option>
                                        </select>
                                        <input class="input input-date until" type="date" name="until" value="<?php echo date("Y-m-d", strtotime("+14 days")); ?>" hidden />
                                        <button class="button button-secondary" type="submit">Aplicar</button>
                                    </form>
                                </details>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>

        <article class="panel finance-orders">
            <h2>Histórico de módulos</h2>
            <?php if(empty($notices)): ?>
                <p class="empty">Nenhuma mudança registrada ainda.</p>
            <?php else: ?>
                <ul class="cash-list cash-statement">
                    <?php foreach($notices as $n): ?>
                        <li><div class="cash-desc"><strong><?php echo $e(preg_replace("/ · por .*$/", "", preg_replace("/^.*?\): /", "", $n['message']))); ?></strong><small><?php echo date("d/m/Y H:i", strtotime($n['created'])); ?> · <?php echo $e($n['actor_name']); ?> · aviso: <?php echo $n['sent_email'] ? "e-mail ✓" : "e-mail –"; ?> <?php echo $n['sent_whatsapp'] ? "WhatsApp ✓" : "WhatsApp –"; ?></small></div><div></div><div></div></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>

        <article class="panel finance-orders">
            <h2>Faturas</h2>
            <?php $invoicesBack = "/admin/loja/".(int) $s['id']; require("views/admin/invoice_table.php"); ?>
        </article>
    </div>
</section>
<?php require_once("views/footer.php"); ?>
