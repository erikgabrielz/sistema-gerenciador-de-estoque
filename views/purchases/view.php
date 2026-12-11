<?php
    require_once("views/header.php");
    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $e = function($v){ return htmlspecialchars((string) $v); };
    $p = $purchase;
?>
<section class="container finance-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1>Compra #<?php echo (int) $p['id']; ?></h1>
                <p class="subtitle-muted"><?php echo date("d/m/Y", strtotime($p['purchase_date'])); ?><?php echo $p['supplier'] ? " · ".$e($p['supplier']) : ""; ?><?php echo $p['invoice'] ? " · NF ".$e($p['invoice']) : ""; ?> · <?php echo $e($p['user_name']); ?></p>
            </div>
            <div class="title-actions">
                <a class="button button-secondary button-text" href="/compras">Compras</a>
                <a class="button button-primary button-text" href="/compras/nova">+ Outra compra</a>
            </div>
        </div>
    </article>
    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?>"><div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div></article>
    <?php endif; ?>
    <div class="finance-grid">
        <article class="panel finance-orders">
            <div class="report-table">
                <table>
                    <thead><tr><th>Item</th><th>Qtd</th><th>Custo unitário</th><th>Total</th><th>Custo médio (antes → depois)</th></tr></thead>
                    <tbody>
                        <?php foreach($p['items'] as $i): ?>
                            <tr><td><?php echo $e($i['description']); ?></td><td><?php echo (int) $i['quantity']; ?></td><td><?php echo $money($i['unit_cost']); ?></td><td><?php echo $money($i['unit_cost'] * $i['quantity']); ?></td><td><?php echo $money($i['old_cost'])." → ".$money($i['new_cost']); ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td>Total</td><td></td><td></td><td><?php echo $money($p['total']); ?></td><td></td></tr></tfoot>
                </table>
            </div>
            <p class="details-muted">Pagamento: <?php echo $p['cash_paid_at'] ? "pago em ".date("d/m/Y", strtotime($p['cash_paid_at'])).($p['cash_method'] ? " · ".$e(CashFlow::METHODS[$p['cash_method']] ?? $p['cash_method']) : "") : ($p['cash_due'] ? "a pagar, vence ".date("d/m/Y", strtotime($p['cash_due']))." (está em Financeiro &gt; Fluxo de caixa &gt; Contas a pagar)" : "–"); ?></p>
            <?php if($p['notes']): ?><p><?php echo $e($p['notes']); ?></p><?php endif; ?>
        </article>
    </div>
</section>
<?php require_once("views/footer.php"); ?>
