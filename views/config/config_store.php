<?php
    $settingsActive = "loja";
    require("views/config/top.php");
    $v = function($key) use ($store){ return htmlspecialchars($store[$key]); };
?>

<article class="settings-card">
    <h2>Dados da loja</h2>
    <p class="form-hint">Aparecem no cabeçalho, na O.S impressa, na página de acompanhamento e nas mensagens.</p>
        <form method="POST" id="form-store" action="<?php echo BASE_URL; ?>/configuracoes/salvarLoja" enctype="multipart/form-data">

            <h3 class="form-section">Identidade</h3>

            <div class="logo-field">
                <img class="logo-preview" id="logo-preview" src="<?php echo Setting::logoUrl(); ?>" alt="Logo da loja" />
                <div>
                    <label class="label" for="store_logo">Logo da loja</label>
                    <input class="input input-file" type="file" name="store_logo" id="store_logo" accept="image/png,image/jpeg,image/webp" />
                    <p class="form-hint">PNG, JPG ou WEBP até 2 MB. Aparece no cabeçalho, na impressão e na página de acompanhamento.</p>
                    <?php if(!empty($store['store_logo'])): ?>
                        <label class="checkbox"><input type="checkbox" name="remove_logo" value="1" /> Remover logo atual</label>
                    <?php endif; ?>
                </div>
            </div>

            <label class="label" for="store_name">Nome da loja *</label>
            <input class="input" type="text" name="store_name" id="store_name" maxlength="60" value="<?php echo $v("store_name"); ?>" required />

            <div class="form-grid">
                <div>
                    <label class="label" for="store_document">CNPJ / CPF</label>
                    <input class="input" type="text" name="store_document" id="store_document" maxlength="20" value="<?php echo $v("store_document"); ?>" />
                </div>
                <div>
                    <label class="label" for="store_email">E-mail</label>
                    <input class="input" type="email" name="store_email" id="store_email" maxlength="100" value="<?php echo $v("store_email"); ?>" />
                </div>
            </div>

            <h3 class="form-section">Contato</h3>

            <div class="form-grid">
                <div>
                    <label class="label" for="store_phone">Telefone</label>
                    <input class="input" type="tel" name="store_phone" id="store_phone" maxlength="20" value="<?php echo $v("store_phone"); ?>" placeholder="(46) 3333-0000" />
                </div>
                <div>
                    <label class="label" for="store_whatsapp">WhatsApp da loja</label>
                    <input class="input" type="tel" name="store_whatsapp" id="store_whatsapp" maxlength="20" value="<?php echo $v("store_whatsapp"); ?>" placeholder="(46) 99999-0000" />
                </div>
            </div>
            <p class="form-hint">O WhatsApp da loja vira um botão "Falar com a loja" na página de acompanhamento do cliente.</p>

            <label class="label" for="store_address">Endereço</label>
            <input class="input" type="text" name="store_address" id="store_address" maxlength="150" value="<?php echo $v("store_address"); ?>" placeholder="Rua, número - bairro - cidade/UF" />

            <p class="form-hint">Prazo de entrega e garantia agora ficam em <a class="details-link" href="/configuracoes/os">Ordens de serviço</a>.</p>

            <div class="settings-actions">
                <input class="button button-primary" type="submit" value="Salvar dados da loja" />
            </div>
        </form>
</article>

<script>
    // Mostra a logo escolhida antes de salvar
    document.getElementById("store_logo").addEventListener("change", (event) => {
        const file = event.target.files[0];
        if (file) document.getElementById("logo-preview").src = URL.createObjectURL(file);
    });
</script>

<?php require("views/config/bottom.php"); ?>
