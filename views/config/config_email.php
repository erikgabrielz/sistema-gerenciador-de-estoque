<?php
    $settingsActive = "email";
    require("views/config/top.php");
    $e = function($v){ return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8"); };
    $configured = $store['smtp_host'] !== "" && $store['smtp_user'] !== "";
?>

<form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvarEmail" id="form-smtp">
    <article class="settings-card">
        <div class="settings-card-header">
            <div>
                <h2>Envio de e-mail</h2>
                <p class="form-hint">Usado no "Esqueceu a senha?" da tela de login para mandar o link de redefinição.</p>
            </div>
            <span class="tag <?php echo $configured ? "tag-ok" : ""; ?>"><?php echo $configured ? "Configurado" : "Não configurado"; ?></span>
        </div>

        <label class="label">Provedor</label>
        <div class="chips" id="smtp-presets">
            <button type="button" class="chip" data-host="smtp.gmail.com" data-port="587" data-secure="tls">Gmail</button>
            <button type="button" class="chip" data-host="smtp-mail.outlook.com" data-port="587" data-secure="tls">Outlook / Hotmail</button>
            <button type="button" class="chip" data-host="smtp.hostinger.com" data-port="465" data-secure="ssl">Hostinger</button>
            <button type="button" class="chip" data-host="" data-port="587" data-secure="tls">Outro</button>
        </div>
        <p class="form-hint" id="gmail-hint">No Gmail, use uma <strong>senha de app</strong> (Conta Google → Segurança → Verificação em duas etapas → Senhas de app), não a senha normal do e-mail.</p>

        <div class="form-grid">
            <div>
                <label class="label" for="smtp_host">Servidor SMTP</label>
                <input class="input" type="text" name="smtp_host" id="smtp_host" maxlength="100" placeholder="smtp.gmail.com" value="<?php echo $e($store['smtp_host']); ?>" />
            </div>
            <div class="form-grid">
                <div>
                    <label class="label" for="smtp_port">Porta</label>
                    <input class="input" type="number" name="smtp_port" id="smtp_port" min="1" max="65535" value="<?php echo $e($store['smtp_port']); ?>" />
                </div>
                <div>
                    <label class="label" for="smtp_secure">Segurança</label>
                    <select class="input" name="smtp_secure" id="smtp_secure">
                        <?php foreach(["tls" => "TLS (587)", "ssl" => "SSL (465)", "none" => "Nenhuma"] as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo $store['smtp_secure'] == $value ? "selected" : ""; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label class="label" for="smtp_user">E-mail / usuário</label>
                <input class="input" type="text" name="smtp_user" id="smtp_user" maxlength="100" placeholder="loja@gmail.com" autocomplete="off" value="<?php echo $e($store['smtp_user']); ?>" />
            </div>
            <div>
                <label class="label" for="smtp_pass">Senha <?php echo $store['smtp_pass'] !== "" ? "<small>(deixe vazio para manter a atual)</small>" : ""; ?></label>
                <input class="input" type="password" name="smtp_pass" id="smtp_pass" maxlength="200" placeholder="<?php echo $store['smtp_pass'] !== "" ? "••••••••  (salva)" : "Senha de app"; ?>" autocomplete="new-password" />
            </div>
            <div>
                <label class="label" for="smtp_from_name">Nome do remetente</label>
                <input class="input" type="text" name="smtp_from_name" id="smtp_from_name" maxlength="60" placeholder="<?php echo $e($store['store_name']); ?>" value="<?php echo $e($store['smtp_from_name']); ?>" />
            </div>
            <div>
                <label class="label" for="smtp_from">E-mail do remetente <small>(opcional)</small></label>
                <input class="input" type="email" name="smtp_from" id="smtp_from" maxlength="100" placeholder="Igual ao usuário" value="<?php echo $e($store['smtp_from']); ?>" />
            </div>
        </div>
    </article>

    <div class="settings-actions sticky-actions">
        <?php if($configured): ?>
            <button type="button" class="button button-secondary" onclick="confirmAndGo({ title: 'Remover configuração', message: 'Apagar os dados do SMTP? O &quot;Esqueceu a senha?&quot; deixa de funcionar até configurar de novo.', confirmText: 'Remover', danger: true }, '<?php echo BASE_URL; ?>/configuracoes/removerEmail')">Remover</button>
            <button type="submit" class="button button-secondary" name="test" value="1">Salvar e enviar teste</button>
        <?php endif; ?>
        <input class="button button-primary" type="submit" value="Salvar" />
    </div>
</form>

<article class="settings-card">
    <h2>Teste</h2>
    <p class="form-hint">Depois de salvar, use "Salvar e enviar teste": um e-mail vai para <strong><?php echo $e($_SESSION['email']); ?></strong> (o e-mail da sua conta). Se der erro, a mensagem mostra o motivo.</p>
</article>

<script>
    // Preenche servidor, porta e segurança pelo provedor escolhido
    document.querySelectorAll("#smtp-presets .chip").forEach(chip => {
        chip.addEventListener("click", () => {
            document.getElementById("smtp_host").value = chip.dataset.host;
            document.getElementById("smtp_port").value = chip.dataset.port;
            document.getElementById("smtp_secure").value = chip.dataset.secure;
            document.querySelectorAll("#smtp-presets .chip").forEach(other => other.classList.toggle("active", other === chip));
            (chip.dataset.host ? document.getElementById("smtp_user") : document.getElementById("smtp_host")).focus();
        });
    });

    // Marca o provedor atual
    const currentHost = document.getElementById("smtp_host").value;
    document.querySelectorAll("#smtp-presets .chip").forEach(chip => {
        if (currentHost && chip.dataset.host === currentHost) chip.classList.add("active");
    });
</script>

<?php require("views/config/bottom.php"); ?>
