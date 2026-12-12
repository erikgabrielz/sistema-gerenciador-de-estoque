<?php require("views/admin/top.php"); ?>
    <div class="finance-grid">
        <?php foreach($modules as $m): ?>
            <article class="panel">
                <form method="POST" action="/admin/salvarModulo/<?php echo $e($m['module_key']); ?>" class="caixa-form">
                    <?php echo $csrf; ?>
                    <label class="label">Nome</label>
                    <input class="input" name="name" value="<?php echo $e($m['name']); ?>" maxlength="80" />
                    <label class="label">Descrição (aparece para a loja)</label>
                    <input class="input" name="description" value="<?php echo $e($m['description']); ?>" maxlength="255" />
                    <div class="cash-two">
                        <div><label class="label">Ativação (uma vez)</label><input class="input money-field" name="setup_fee" value="<?php echo $money($m['setup_fee']); ?>" /></div>
                        <div><label class="label">Mensalidade</label><input class="input money-field" name="monthly_fee" value="<?php echo $money($m['monthly_fee']); ?>" /></div>
                    </div>
                    <label class="switch-row"><span><strong>À venda</strong><small>Desligado: lojas novas não podem contratar (quem já tem continua).</small></span><input type="checkbox" class="switch" name="active" value="1" <?php echo (int) $m['active'] ? "checked" : ""; ?> /></label>
                    <button class="button button-primary" type="submit">Salvar</button>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<script src="<?php echo Asset::url("/assets/js/caixa.js"); ?>"></script>
<?php require_once("views/footer.php"); ?>
