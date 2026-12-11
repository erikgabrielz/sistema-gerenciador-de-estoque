<?php
    $settingsActive = "pagamentos";
    require("views/config/top.php");
    $pct = function($key) use ($store){ return htmlspecialchars(str_replace(".", ",", rtrim(rtrim(number_format((float) $store[$key], 2, ".", ""), "0"), "."))); };
?>

<form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvar/pagamentos">
    <article class="settings-card">
        <h2>Taxas da maquininha</h2>
        <p class="form-hint">Percentual que a operadora desconta em cada venda. O sistema lança a taxa como saída no fluxo de caixa, então o saldo bate com o que cai na conta. Deixe 0 se não usa.</p>

        <div class="form-grid fee-grid">
            <?php foreach([
                "fee_debito" => "Cartão de débito",
                "fee_credito" => "Crédito à vista (1x)",
                "fee_credito_parcelado" => "Crédito parcelado (2x ou mais)",
                "fee_pix" => "Pix na maquininha"
            ] as $key => $label): ?>
                <div>
                    <label class="label" for="<?php echo $key; ?>"><?php echo $label; ?></label>
                    <div class="inline-field">
                        <input class="input" type="text" inputmode="decimal" name="<?php echo $key; ?>" id="<?php echo $key; ?>" value="<?php echo $pct($key); ?>" />
                        <span>%</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="form-hint">Exemplo: débito 1,99% numa venda de R$ 100,00 lança R$ 1,99 de taxa. Pix direto na conta da loja normalmente não tem taxa.</p>
    </article>

    <article class="settings-card">
        <h2>Caixa do dia</h2>
        <label class="switch-row">
            <span>
                <strong>Só receber com o caixa aberto</strong>
                <small>Bloqueia pagamentos e vendas enquanto ninguém abriu o caixa. Ajuda a conferir a gaveta no fim do dia.</small>
            </span>
            <input type="checkbox" class="switch" name="require_cash_open" value="1" <?php echo $store['require_cash_open'] === "1" ? "checked" : ""; ?> />
        </label>

        <label class="label" for="pos_receipt_footer">Mensagem no rodapé do recibo</label>
        <input class="input" type="text" name="pos_receipt_footer" id="pos_receipt_footer" maxlength="150" value="<?php echo htmlspecialchars($store['pos_receipt_footer']); ?>" />

        <div class="settings-actions">
            <input class="button button-primary" type="submit" value="Salvar" />
        </div>
    </article>
</form>

<?php require("views/config/bottom.php"); ?>
