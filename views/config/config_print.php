<?php
    $settingsActive = "impressao";
    require("views/config/top.php");
    $toggles = [
        "print_qr" => ["QR code de acompanhamento", "Na via do cliente, com o link e o código para acompanhar o serviço."],
        "print_checklist" => ["Checklist de entrada", "Itens testados na chegada do aparelho (nas duas vias)."],
        "print_signatures" => ["Campos de assinatura", "Linhas para assinatura do cliente e do técnico."]
    ];
?>

<form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvar/impressao">
    <article class="settings-card">
        <h2>O que sai na O.S impressa</h2>
        <p class="form-hint">O cabeçalho usa os <a class="details-link" href="/configuracoes/loja">dados da loja</a> e o termo de garantia fica em <a class="details-link" href="/configuracoes/os">Ordens de serviço</a>.</p>

        <?php foreach($toggles as $key => $toggle): ?>
            <label class="switch-row">
                <span>
                    <strong><?php echo $toggle[0]; ?></strong>
                    <small><?php echo $toggle[1]; ?></small>
                </span>
                <input type="checkbox" class="switch" name="<?php echo $key; ?>" value="1" <?php echo $store[$key] === "1" ? "checked" : ""; ?> />
            </label>
        <?php endforeach; ?>
    </article>

    <article class="settings-card">
        <h2>Texto do rodapé</h2>
        <p class="form-hint">Aparece no final das duas vias, abaixo da garantia. Ex.: horário de funcionamento, chave Pix, redes sociais.</p>
        <textarea class="input textarea" name="print_footer" rows="3" placeholder="Ex.: Atendimento de segunda a sexta, 8h às 18h · Pix: loja@exemplo.com · @minhaloja"><?php echo htmlspecialchars($store['print_footer']); ?></textarea>
    </article>

    <div class="settings-actions sticky-actions">
        <a class="button button-secondary" href="/servicos">Testar numa O.S</a>
        <input class="button button-primary" type="submit" value="Salvar configurações" />
    </div>
</form>

<?php require("views/config/bottom.php"); ?>
