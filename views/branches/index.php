<?php
    $settingsActive = "filiais";
    require("views/config/top.php");
    $e = function($v){ return htmlspecialchars((string) $v); };
    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $csrf = '<input type="hidden" name="csrf_token" value="'.$e($csrfToken).'" />';
    $field = function($b, $k){ return $b ? htmlspecialchars((string) $b[$k]) : ""; };
?>

<?php if(!$hasModule): ?>
    <article class="settings-card plan-alert" style="border-color:#2563eb;background:rgba(37,99,235,.08)">
        <h2>Tem mais de uma unidade?</h2>
        <p class="form-hint">Com o módulo <strong>Filiais</strong>, cada unidade tem O.S, estoque, caixa e PDV próprios, os clientes são compartilhados, dá para transferir peças entre elas e ver o financeiro por filial ou consolidado. <?php if($module): ?>Mensalidade de <?php echo $money($module['monthly_fee']); ?> por filial extra (a matriz está incluída).<?php endif; ?></p>
        <a class="button button-primary" href="/configuracoes/plano" style="width:auto">Ver em Plano e módulos</a>
    </article>
<?php endif; ?>

<article class="settings-card">
    <h2>Unidades</h2>
    <p class="form-hint">A matriz é a unidade principal. Troque a filial em que está trabalhando pelo seletor no topo da tela.</p>
    <div class="team-list">
        <?php foreach($branches as $b): ?>
            <?php $st = $stats[(int) $b['id']] ?? null; ?>
            <details class="team-row branch-row <?php echo (int) $b['active'] ? "" : "team-off"; ?>">
                <summary>
                    <div class="avatar"><?php echo $e(strtoupper(mb_substr($b['name'], 0, 1))); ?></div>
                    <div class="team-info">
                        <strong><?php echo $e($b['name']); ?> <?php if((int) $b['is_main']): ?><span class="tag tag-ok">Matriz</span><?php endif; ?><?php if(!(int) $b['active']): ?><span class="tag tag-warn">Desativada</span><?php endif; ?></strong>
                        <small><?php echo $e(implode(" · ", array_filter([$b['document'], $b['phone'], $b['address']]))) ?: "Sem dados de contato"; ?></small>
                        <?php if($st): ?><small><?php echo (int) $st['open_orders']; ?> O.S em aberto · <?php echo (int) $st['units']; ?> peças (<?php echo $money($st['stock_value']); ?>) · recebido no mês <?php echo $money($st['month_in']); ?><?php echo (int) $st['cash_open'] ? " · <span class=\"positive\">caixa aberto</span>" : ""; ?></small><?php endif; ?>
                    </div>
                    <span class="link-button">editar</span>
                </summary>
                <form method="POST" action="/filiais/salvar/<?php echo (int) $b['id']; ?>" class="branch-form">
                    <?php echo $csrf; ?>
                    <div class="form-grid">
                        <div><label class="label">Nome</label><input class="input" name="name" maxlength="80" value="<?php echo $field($b, "name"); ?>" required /></div>
                        <div><label class="label">CNPJ</label><input class="input" name="document" maxlength="30" value="<?php echo $field($b, "document"); ?>" /></div>
                        <div><label class="label">Telefone / WhatsApp</label><input class="input" name="phone" maxlength="30" value="<?php echo $field($b, "phone"); ?>" /></div>
                        <div><label class="label">Endereço</label><input class="input" name="address" maxlength="200" value="<?php echo $field($b, "address"); ?>" /></div>
                    </div>
                    <div class="settings-actions">
                        <button class="button button-primary" type="submit">Salvar</button>
                    </div>
                </form>
                <?php if(!(int) $b['is_main']): ?>
                    <form method="POST" action="/filiais/situacao/<?php echo (int) $b['id']; ?>" onsubmit="return confirm('Tem certeza?')">
                        <?php echo $csrf; ?>
                        <?php if((int) $b['active']): ?>
                            <button class="button button-secondary" type="submit">Desativar filial</button>
                        <?php else: ?>
                            <input type="hidden" name="active" value="1" /><button class="button button-secondary" type="submit">Reativar filial</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
    </div>
</article>

<?php if($hasModule): ?>
    <article class="settings-card">
        <h2>Nova filial</h2>
        <form method="POST" action="/filiais/salvar">
            <?php echo $csrf; ?>
            <div class="form-grid">
                <div><label class="label">Nome</label><input class="input" name="name" maxlength="80" placeholder="Ex.: Shopping Centro" required /></div>
                <div><label class="label">CNPJ (opcional)</label><input class="input" name="document" maxlength="30" /></div>
                <div><label class="label">Telefone / WhatsApp</label><input class="input" name="phone" maxlength="30" /></div>
                <div><label class="label">Endereço</label><input class="input" name="address" maxlength="200" /></div>
            </div>
            <div class="settings-actions"><button class="button button-primary" type="submit">Criar filial</button></div>
        </form>
    </article>

    <article class="settings-card">
        <h2>Como funciona</h2>
        <ol class="steps">
            <li><strong>Clientes, catálogo (marcas, modelos) e configurações</strong> são da empresa e valem em todas as filiais.</li>
            <li><strong>O.S, estoque, caixa do dia, PDV e compras</strong> são de cada filial. O sistema usa a filial escolhida no topo da tela.</li>
            <li>Peças passam de uma filial para outra em <a href="/filiais/transferir" style="color:#93c5fd">Transferir peças</a>; o custo vai junto.</li>
            <li>No <strong>Financeiro</strong>, escolha uma filial ou "Todas" para ver o consolidado. Despesas como aluguel podem ser lançadas em uma filial ou como "Geral (empresa)".</li>
            <li>Em <a href="/configuracoes/equipe" style="color:#93c5fd">Equipe</a>, defina em quais filiais cada pessoa trabalha.</li>
        </ol>
    </article>
<?php endif; ?>

<?php require("views/config/bottom.php"); ?>
