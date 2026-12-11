<?php
    require_once("views/header.php");
    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $e = function($v){ return htmlspecialchars((string) $v); };
?>
<section class="container finance-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1>Compras e reposição</h1>
                <p class="subtitle-muted">Entrada de mercadoria, custo médio e o que precisa comprar</p>
            </div>
            <div class="title-actions">
                <a class="button button-secondary button-text" href="/">Voltar ao estoque</a>
                <a class="button button-primary button-text" href="/compras/nova">+ Registrar compra</a>
            </div>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?>"><div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div></article>
    <?php endif; ?>

    <div class="finance-grid">
        <article class="panel finance-orders">
            <div class="panel-header">
                <h2>Precisa repor (<?php echo count($restock); ?>)</h2>
                <?php if(!empty($restock)): ?>
                    <a class="button button-secondary" id="restock-buy" href="/compras/nova?itens=<?php echo implode(",", array_column($restock, "id")); ?>">Comprar todos</a>
                <?php endif; ?>
            </div>
            <?php if(empty($restock)): ?>
                <p class="empty">Nenhum item abaixo do mínimo. 👍</p>
            <?php else: ?>
                <div class="report-table">
                    <table>
                        <thead><tr><th>Item</th><th>Fornecedor</th><th>Tem</th><th>Mínimo</th><th>Saiu em 30 dias</th><th>Sugestão</th><th>Último custo</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach($restock as $row): ?>
                                <tr>
                                    <td><strong><?php echo $e($row['name']); ?></strong></td>
                                    <td><?php echo $e($row['supplier']); ?></td>
                                    <td class="<?php echo $row['quantity'] <= 0 ? "negative" : ""; ?>"><?php echo (int) $row['quantity']; ?></td>
                                    <td><?php echo (int) $row['minimum']; ?></td>
                                    <td><?php echo (int) $row['used_30d']; ?></td>
                                    <td><strong><?php echo max(1, (int) $row['minimum'] * 2 - (int) $row['quantity']); ?></strong></td>
                                    <td><?php echo $money($row['price']); ?></td>
                                    <td><a class="link-button" href="/compras/nova?item=<?php echo (int) $row['id']; ?>">comprar</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="details-muted">Sugestão = o dobro do mínimo menos o que tem. Ajuste o mínimo de cada item na edição do estoque.</p>
            <?php endif; ?>
        </article>

        <article class="panel finance-orders">
            <h2>Últimas compras</h2>
            <?php if(empty($purchases)): ?>
                <p class="empty">Nenhuma compra registrada ainda.</p>
            <?php else: ?>
                <ul class="cash-list cash-statement">
                    <?php foreach($purchases as $p): ?>
                        <li>
                            <div class="cash-desc">
                                <strong><a class="link-button" href="/compras/ver/<?php echo (int) $p['id']; ?>">Compra #<?php echo (int) $p['id']; ?></a><?php echo $p['supplier'] ? " · ".$e($p['supplier']) : ""; ?><?php echo $p['invoice'] ? " · NF ".$e($p['invoice']) : ""; ?></strong>
                                <small><?php echo date("d/m/Y", strtotime($p['purchase_date'])); ?> · <?php echo (int) $p['units']; ?> unidade(s) · <?php echo $e($p['user_name']); ?> · <?php echo $p['cash_paid_at'] ? "paga" : ($p['cash_due'] ? "vence ".date("d/m/Y", strtotime($p['cash_due'])) : ""); ?></small>
                            </div>
                            <div class="cash-amount negative"><?php echo $money($p['total']); ?></div><div></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>
    </div>
</section>
<?php require_once("views/footer.php"); ?>
