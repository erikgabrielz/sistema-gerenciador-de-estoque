<?php
    $settingsActive = "parcerias";
    require("views/config/top.php");
    $e = function($v){ return htmlspecialchars((string) $v); };
    $csrf = '<input type="hidden" name="csrf_token" value="'.$e($csrfToken).'" />';

    // Opções da parceria (filiais, quantidade, preço)
    $optionsForm = function($p) use ($branches, $e){
        $chosen = $p ? array_filter(array_map("intval", explode(",", (string) $p['branches']))) : [];
        $html = "";
        if(count($branches) > 1){
            $html .= '<div class="partner-options"><span>Filiais:</span>';
            foreach($branches as $b){
                $html .= '<label><input type="checkbox" name="branches[]" value="'.(int) $b['id'].'" '.(empty($chosen) || in_array((int) $b['id'], $chosen) ? "checked" : "").' /> '.$e($b['name']).'</label>';
            }
            $html .= '</div>';
        }
        $html .= '<div class="partner-options">';
        $html .= '<label><input type="checkbox" name="show_quantity" value="1" '.(!$p || (int) $p['show_quantity'] ? "checked" : "").' /> Mostrar quantidade</label>';
        $html .= '<label><input type="checkbox" name="show_price" value="1" '.(!$p || (int) $p['show_price'] ? "checked" : "").' /> Mostrar preço de venda</label>';
        $html .= '<label><input type="checkbox" name="allow_use" value="1" '.($p && (int) $p['allow_use'] ? "checked" : "").' /> Permitir usar as peças nas O.S dele (baixa no meu estoque ao concluir, pelo preço de venda)</label>';
        $html .= '</div>';
        return $html;
    };
?>

<?php if(!empty($received)): ?>
    <article class="settings-card">
        <h2>Estoques que você pode consultar</h2>
        <p class="form-hint">Empresas parceiras que liberaram o estoque delas para a sua loja (somente consulta).</p>
        <div class="team-list">
            <?php foreach($received as $p): ?>
                <div class="team-row">
                    <div class="avatar"><?php echo $e(strtoupper(mb_substr($p['store_name'] ?: "?", 0, 1))); ?></div>
                    <div class="team-info">
                        <strong><?php echo $e($p['store_name'] ?: "Empresa #".$p['owner_store']); ?></strong>
                        <small><?php echo $e(implode(" · ", array_filter([$p['store_phone'], $p['store_address']]))); ?></small>
                        <?php if($p['note']): ?><small>“<?php echo $e($p['note']); ?>”</small><?php endif; ?>
                    </div>
                    <div class="team-actions">
                        <a class="button button-primary" href="/parcerias/estoque/<?php echo (int) $p['id']; ?>">Ver estoque</a>
                        <?php if($isOwner): ?>
                            <form method="POST" action="/parcerias/revogar/<?php echo (int) $p['id']; ?>" onsubmit="return confirm('Remover esta parceria? Você deixa de ver o estoque dela.')"><?php echo $csrf; ?><button class="button button-secondary" type="submit">Remover</button></form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </article>
<?php endif; ?>

<?php if($isOwner): ?>
    <article class="settings-card">
        <h2>Seu código de parceria</h2>
        <p class="form-hint">Passe este código para a empresa que vai <strong>liberar o estoque dela para você</strong>. Ele não dá acesso a nada da sua loja.</p>
        <div class="team-access-box"><div><span>Código</span><strong><?php echo $e($code); ?></strong></div></div>
        <div class="settings-actions">
            <button type="button" class="button button-secondary" onclick="navigator.clipboard.writeText('<?php echo $e($code); ?>').then(() => showToast('Código copiado!', 'success'))">Copiar</button>
            <form method="POST" action="/parcerias/novoCodigo" onsubmit="return confirm('Gerar um código novo? O atual deixa de funcionar.')"><?php echo $csrf; ?><button class="button button-secondary" type="submit">Gerar outro código</button></form>
        </div>
    </article>

    <article class="settings-card">
        <h2>Liberar meu estoque para outra empresa</h2>
        <?php if(!$canShare): ?>
            <p class="form-hint">🔒 Para liberar o seu estoque, o módulo <strong>Estoque e PDV</strong> precisa estar ativo.</p>
        <?php else: ?>
            <p class="form-hint">A outra empresa passa a <strong>consultar</strong> o seu estoque: peças, modelos, marcas e, se você quiser, quantidade e preço de venda. Ela <strong>não vê</strong> custo, clientes, O.S, financeiro nem nada mais, e não consegue alterar nada. Você corta o acesso quando quiser.</p>
            <form method="POST" action="/parcerias/liberar">
                <?php echo $csrf; ?>
                <div class="form-grid">
                    <div><label class="label" for="code">Código de parceria da outra empresa</label><input class="input" id="code" name="code" maxlength="9" placeholder="Ex.: K7Q2-M9XA" required style="text-transform:uppercase" /></div>
                    <div><label class="label" for="note">Recado (opcional)</label><input class="input" id="note" name="note" maxlength="200" placeholder="Ex.: chame no WhatsApp para reservar" /></div>
                </div>
                <?php echo $optionsForm(null); ?>
                <div class="settings-actions"><button class="button button-primary" type="submit">Liberar consulta</button></div>
            </form>
        <?php endif; ?>
    </article>

    <article class="settings-card">
        <h2>Empresas que consultam o seu estoque</h2>
        <?php if(empty($given)): ?>
            <p class="form-hint">Você ainda não liberou o estoque para ninguém.</p>
        <?php else: ?>
            <div class="team-list">
                <?php foreach($given as $p): ?>
                    <details class="team-row branch-row <?php echo $p['status'] == "ativa" ? "" : "team-off"; ?>">
                        <summary>
                            <div class="avatar"><?php echo $e(strtoupper(mb_substr($p['store_name'] ?: "?", 0, 1))); ?></div>
                            <div class="team-info">
                                <strong><?php echo $e($p['store_name'] ?: "Empresa #".$p['partner_store']); ?> <?php echo $p['status'] == "ativa" ? '<span class="tag tag-ok">acesso liberado</span>' : '<span class="tag">acesso cortado</span>'; ?></strong>
                                <small>Desde <?php echo date("d/m/Y", strtotime($p['created'])); ?> · <?php echo (int) $p['views']; ?> consulta(s)<?php echo $p['last_view'] ? " · última em ".date("d/m/Y H:i", strtotime($p['last_view'])) : ""; ?></small>
                                <small><?php echo (int) $p['show_quantity'] ? "vê quantidade" : "não vê quantidade"; ?> · <?php echo (int) $p['show_price'] ? "vê preço de venda" : "não vê preço"; ?><?php echo $p['branches'] ? " · filiais selecionadas" : ""; ?><?php echo (int) $p['allow_use'] ? " · <strong>pode usar peças nas O.S</strong>" : ""; ?></small>
                            </div>
                            <?php if($p['status'] == "ativa"): ?><span class="link-button">editar</span><?php endif; ?>
                        </summary>
                        <?php if($p['status'] == "ativa"): ?>
                            <form method="POST" action="/parcerias/salvar/<?php echo (int) $p['id']; ?>">
                                <?php echo $csrf; ?>
                                <label class="label">Recado</label><input class="input" name="note" maxlength="200" value="<?php echo $e($p['note']); ?>" />
                                <?php echo $optionsForm($p); ?>
                                <div class="settings-actions"><button class="button button-primary" type="submit">Salvar</button></div>
                            </form>
                            <form method="POST" action="/parcerias/revogar/<?php echo (int) $p['id']; ?>" onsubmit="return confirm('Cortar o acesso desta empresa ao seu estoque?')"><?php echo $csrf; ?><button class="button button-danger" type="submit">Cortar acesso</button></form>
                        <?php endif; ?>
                    </details>
                <?php endforeach; ?>
            </div>
            <p class="form-hint">Para liberar de novo uma empresa que teve o acesso cortado, use o código dela no formulário acima.</p>
        <?php endif; ?>
    </article>

    <?php if(!empty($usedByPartners)): ?>
        <article class="settings-card">
            <h2>Peças suas usadas por parceiros</h2>
            <p class="form-hint">Peças do seu estoque que parceiros colocaram nas O.S deles. A baixa no seu estoque acontece quando a O.S deles é concluída. Valor = seu preço de venda.</p>
            <div class="report-table">
                <table>
                    <thead><tr><th>Empresa</th><th>Peça</th><th>Qtd.</th><th>Valor</th><th>Situação</th></tr></thead>
                    <tbody>
                        <?php foreach($usedByPartners as $u): ?>
                            <?php $done = in_array($u['status'], ["concluida", "entregue"]); ?>
                            <tr>
                                <td><?php echo $e($u['partner_name'] ?: "Empresa #".$u['partner_store']); ?><small>O.S #<?php echo (int) $u['order_id']; ?></small></td>
                                <td><?php echo $e($u['description']); ?></td>
                                <td><?php echo (int) $u['quantity']; ?></td>
                                <td>R$ <?php echo number_format((float) $u['cost'] * (int) $u['quantity'], 2, ",", "."); ?></td>
                                <td><?php echo $done ? '<span class="tag tag-ok">baixada '.($u['finished_at'] ? date("d/m/Y", strtotime($u['finished_at'])) : "").'</span>' : ($u['status'] == "cancelada" ? '<span class="tag">O.S cancelada</span>' : '<span class="tag tag-warn">reservada na O.S</span>'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    <?php endif; ?>
<?php elseif(empty($received)): ?>
    <article class="settings-card"><p class="form-hint">Nenhuma empresa liberou o estoque para a sua loja ainda. O dono da loja gerencia as parcerias.</p></article>
<?php endif; ?>

<?php require("views/config/bottom.php"); ?>
