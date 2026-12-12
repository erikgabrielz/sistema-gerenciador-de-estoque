<?php
    require_once("views/header.php");
    $caixaTab = "pdv";
    $caixaTitle = "Vender (PDV)";
    $caixaSubtitle = $session ? "Caixa aberto" : "<span class=\"negative\">Caixa fechado</span>".(Setting::get("require_cash_open") === "1" ? " · abra o caixa para vender" : "");
    require("views/caixa/top.php");
    $last = isset($_SESSION['pdv_last']) ? (int) $_SESSION['pdv_last'] : 0;
    unset($_SESSION['pdv_last']);
?>

<?php if($last): ?>
    <article class="pdv-done no-print">
        <strong>Venda #<?php echo $last; ?> concluída.</strong>
        <a class="button button-secondary" href="/caixa/recibo/<?php echo $last; ?>" target="_blank">Imprimir / enviar recibo</a>
    </article>
<?php endif; ?>

<form method="POST" action="/caixa/vender" id="pdv-form" class="pdv">
    <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
    <input type="hidden" name="items" id="pdv-items" />

    <article class="panel pdv-catalog">
        <input class="input" type="search" id="pdv-search" placeholder="Buscar peça ou acessório (nome, modelo, marca)" autocomplete="off" />
        <div class="pdv-results" id="pdv-results"></div>
    </article>

    <article class="panel pdv-cart">
        <div class="panel-header">
            <h2>Carrinho</h2>
            <button type="button" class="link-button" id="pdv-clear">Limpar</button>
        </div>
        <div id="pdv-lines"><p class="empty">Busque um item e clique para adicionar.</p></div>

        <div class="pdv-row">
            <label class="label" for="pdv-discount">Desconto</label>
            <div class="pdv-discount">
                <input class="input" id="pdv-discount-value" inputmode="numeric" placeholder="0" />
                <select class="input" id="pdv-discount-type"><option value="reais">R$</option><option value="pct">%</option></select>
            </div>
            <input type="hidden" name="discount" id="pdv-discount" />
        </div>

        <div class="pay-totals">
            <div><span>Subtotal</span><strong id="pdv-subtotal">R$ 0,00</strong></div>
            <div><span>Desconto</span><strong class="negative" id="pdv-discount-show">− R$ 0,00</strong></div>
            <div class="total"><span>Total</span><strong id="pdv-total">R$ 0,00</strong></div>
        </div>

        <label class="label" for="pdv-client">Cliente (opcional)</label>
        <select class="input" name="client" id="pdv-client">
            <option value="">Sem cliente</option>
            <?php foreach($clients as $c): ?>
                <option value="<?php echo $c['id']; ?>"><?php echo $e($c['name'].($c['cpf'] ? " - ".$c['cpf'] : "")); ?></option>
            <?php endforeach; ?>
        </select>

        <h3 class="panel-subtitle">Pagamento</h3>
        <div id="pdv-pay"></div>

        <button type="submit" class="button button-primary pdv-submit" id="pdv-submit" disabled>Concluir venda</button>
    </article>
</form>

<?php if(!empty($recent)): ?>
    <div class="finance-grid">
        <article class="panel finance-orders">
            <h2>Últimas vendas</h2>
            <ul class="cash-list cash-statement">
                <?php foreach($recent as $sale): ?>
                    <li class="<?php echo $sale['canceled_at'] ? "pay-canceled" : ""; ?>">
                        <div class="cash-desc">
                            <strong><a class="link-button" href="/caixa/recibo/<?php echo (int) $sale['id']; ?>" target="_blank">Venda #<?php echo (int) $sale['id']; ?></a><?php echo $sale['client_name'] ? " · ".$e($sale['client_name']) : ""; ?></strong>
                            <small><?php echo date("d/m H:i", strtotime($sale['created'])); ?> · <?php echo (int) $sale['items']; ?> item(ns) · <?php echo $e($sale['user_name']); ?><?php echo $sale['canceled_at'] ? " · cancelada: ".$e($sale['cancel_reason']) : ""; ?></small>
                        </div>
                        <div class="cash-amount <?php echo $sale['canceled_at'] ? "" : "positive"; ?>"><?php echo $money($sale['total']); ?></div>
                        <div class="cash-actions">
                            <?php if(!$sale['canceled_at'] && Access::can("estornar")): ?>
                                <button type="button" class="button button-secondary pdv-cancel" data-id="<?php echo (int) $sale['id']; ?>" data-total="<?php echo $e($money($sale['total'])); ?>">Cancelar</button>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </article>
    </div>
<?php endif; ?>
</section>

<script>
    const PDV = {
        items: <?php echo json_encode($items); ?>,
        preselect: <?php echo (int) $preselect; ?>,
        csrf: <?php echo json_encode($csrfToken); ?>
    };
</script>
<script src="<?php echo Asset::url("/assets/js/pdv.js"); ?>"></script>
<?php require_once("views/footer.php"); ?>
