<?php
    $settingsActive = "estoque";
    require("views/config/top.php");
?>

<form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvar/estoque">
    <article class="settings-card">
        <h2>Alerta de estoque baixo</h2>
        <p class="form-hint">Peças com esta quantidade ou menos aparecem em "Estoque baixo" no Painel.</p>

        <div class="inline-field">
            <input class="input" type="number" name="low_stock_limit" id="low_stock_limit" min="0" max="100" value="<?php echo htmlspecialchars($store['low_stock_limit']); ?>" />
            <span>unidade(s) ou menos</span>
        </div>

        <div class="settings-actions">
            <input class="button button-primary" type="submit" value="Salvar" />
        </div>
    </article>
</form>

<article class="settings-card">
    <h2>Cadastros auxiliares</h2>
    <p class="form-hint">Listas usadas no cadastro do estoque e das O.S.</p>

    <div class="shortcut-grid">
        <?php for($i = 0; $i < count(TABLES); $i++): ?>
            <a class="shortcut" href="/database#table-<?php echo TABLES[$i]; ?>">
                <strong><?php echo TABLES_PT[$i]; ?></strong>
                <small>Adicionar, editar ou apagar</small>
            </a>
        <?php endfor; ?>
    </div>
</article>

<?php require("views/config/bottom.php"); ?>
