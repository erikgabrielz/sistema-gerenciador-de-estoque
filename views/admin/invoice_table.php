<?php if(empty($invoices)): ?>
    <p class="empty">Nenhuma fatura.</p>
<?php else: ?>
    <div class="report-table">
        <table class="admin-table">
            <thead><tr><th>#</th><th>Loja</th><th>Ref.</th><th>Vencimento</th><th>Valor</th><th>Situação</th><th></th></tr></thead>
            <tbody>
                <?php foreach($invoices as $inv): ?>
                    <?php $late = $inv['status'] == "aberta" && $inv['due_date'] < date("Y-m-d"); $full = (new Subscription())->invoice($inv['id']); ?>
                    <tr>
                        <td>#<?php echo (int) $inv['id']; ?></td>
                        <td><a class="link-button" href="/admin/loja/<?php echo (int) $inv['store_id']; ?>"><?php echo $e($inv['store_name'] ?: $inv['owner_name']); ?></a><small><?php echo $e(implode(" · ", array_column($full['items'], "description"))); ?></small></td>
                        <td><?php echo substr($inv['reference'], 5, 2)."/".substr($inv['reference'], 0, 4); ?></td>
                        <td class="<?php echo $late ? "negative" : ""; ?>"><?php echo date("d/m/Y", strtotime($inv['due_date'])); ?></td>
                        <td><?php echo $money($inv['total']); ?></td>
                        <td><?php echo $inv['status'] == "paga" ? "paga<small>".date("d/m/Y", strtotime($inv['paid_at'])).($inv['paid_note'] ? " · ".$e($inv['paid_note']) : "")."</small>" : ($inv['status'] == "cancelada" ? "cancelada" : ($late ? "<span class=\"negative\">vencida</span>" : "em aberto")); ?></td>
                        <td>
                            <form method="POST" action="/admin/fatura/<?php echo (int) $inv['id']; ?>" class="admin-inline">
                                <?php echo $csrf; ?>
                                <input type="hidden" name="back" value="<?php echo $e($invoicesBack); ?>" />
                                <?php if($inv['status'] == "aberta"): ?>
                                    <input class="input" name="note" placeholder="obs. (ex.: Pix 10/12)" maxlength="200" />
                                    <button class="button button-primary" name="action" value="pagar" type="submit">Recebi</button>
                                    <button class="button button-secondary" name="action" value="cancelar" type="submit" onclick="return confirm('Cancelar a fatura?')">Cancelar</button>
                                <?php else: ?>
                                    <button class="button button-secondary" name="action" value="reabrir" type="submit">Reabrir</button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
