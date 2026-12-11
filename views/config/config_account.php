<?php
    $settingsActive = "conta";
    require("views/config/top.php");
    $e = function($v){ return htmlspecialchars((string) $v); };
    $initials = strtoupper(mb_substr(trim($user['name']), 0, 1));
?>

<article class="settings-card">
    <div class="settings-card-header">
        <div class="avatar"><?php echo $e($initials); ?></div>
        <div>
            <h2><?php echo $e($user['name']); ?></h2>
            <p class="form-hint">Usuário de acesso: <strong><?php echo $e($user['user']); ?></strong> &middot; <?php echo $user['level'] == 1 ? "Administrador" : Access::ROLES[Access::role()]; ?></p>
        </div>
    </div>

    <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvarConta">
        <div class="form-grid">
            <div>
                <label class="label" for="account-name">Nome</label>
                <input class="input" type="text" name="name" id="account-name" maxlength="50" value="<?php echo $e($user['name']); ?>" required />
            </div>
            <div>
                <label class="label" for="email">E-mail</label>
                <input class="input" type="email" name="email" id="email" maxlength="100" value="<?php echo $e($user['email']); ?>" required />
                <div class="validate-message" id="email-message"></div>
            </div>
        </div>
        <div class="settings-actions">
            <input class="button button-primary" type="submit" value="Salvar dados" />
        </div>
    </form>
</article>

<article class="settings-card">
    <h2>Alterar senha</h2>
    <p class="form-hint">A senha precisa ter pelo menos 8 caracteres, com letras e números. Ao trocar, os outros aparelhos conectados são desconectados.</p>

    <form method="POST" id="form-password" action="<?php echo BASE_URL; ?>/configuracoes/alterarSenha" valid="true">
        <label class="label" for="current_password">Senha atual</label>
        <input class="input" type="password" name="current_password" id="current_password" autocomplete="current-password" />

        <div class="form-grid">
            <div>
                <label class="label" for="password">Nova senha</label>
                <input class="input" type="password" name="password" id="password" maxlength="72" autocomplete="new-password" required-input />
                <div class="validate-message" id="password-message"></div>
            </div>
            <div>
                <label class="label" for="confirm-password">Confirme a nova senha</label>
                <input class="input" type="password" name="confirm-password" id="confirm-password" maxlength="72" autocomplete="new-password" required-input />
                <div class="validate-message" id="confirm-password-message"></div>
            </div>
        </div>
        <div class="settings-actions">
            <input class="button button-primary" type="submit" value="Alterar senha" />
        </div>
    </form>
</article>

<article class="settings-card" id="minha-assinatura">
    <h2>Minha assinatura</h2>
    <p class="form-hint">Desenhe a sua assinatura uma vez. Ela é usada quando você assina as O.S como técnico, sempre depois que o cliente assina.</p>

    <?php if(!empty($mySignature)): ?>
        <div class="my-signature">
            <img src="<?php echo $e($mySignature['signature']); ?>" alt="Sua assinatura" />
            <small>Cadastrada em <?php echo date("d/m/Y \à\s H:i", strtotime($mySignature['signature_at'])); ?></small>
        </div>
    <?php endif; ?>

    <details class="my-signature-edit" <?php echo empty($mySignature) ? "open" : ""; ?>>
        <summary class="link-button"><?php echo empty($mySignature) ? "Cadastrar assinatura" : "Trocar assinatura"; ?></summary>
        <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvarAssinatura" id="my-signature-form">
            <input type="hidden" name="csrf_token" value="<?php echo $e($signatureCsrf); ?>" />
            <input type="hidden" name="signature" id="my-signature-data" />
            <div class="sign-pad-box"><canvas id="my-signature-pad" aria-label="Quadro para assinar"></canvas><small>Assine aqui com o dedo ou o mouse</small></div>
            <label class="switch-row sign-consent">
                <input type="checkbox" name="agree" value="1" required />
                <span>Autorizo o uso desta assinatura nas O.S que eu assinar como técnico. Cada uso fica registrado com data, hora e IP.</span>
            </label>
            <div class="settings-actions">
                <button type="button" class="button button-secondary" id="my-signature-clear">Limpar</button>
                <button type="submit" class="button button-primary">Salvar assinatura</button>
            </div>
        </form>
    </details>

    <?php if(!empty($mySignature)): ?>
        <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvarAssinatura" onsubmit="return confirm('Remover a sua assinatura cadastrada? As O.S já assinadas continuam assinadas.')">
            <input type="hidden" name="csrf_token" value="<?php echo $e($signatureCsrf); ?>" />
            <input type="hidden" name="remove" value="1" />
            <button type="submit" class="link-button text-error">Remover assinatura</button>
        </form>
    <?php endif; ?>
</article>

<script src="<?php echo Asset::url("/assets/js/signaturePad.js"); ?>"></script>
<script>
    (() => {
        const canvas = document.getElementById("my-signature-pad");
        if (!canvas) return;
        let pad = null;
        const start = () => { if (!pad && canvas.offsetWidth > 0) pad = createSignaturePad(canvas); };
        start();
        document.querySelector(".my-signature-edit").addEventListener("toggle", () => setTimeout(start, 0));
        document.getElementById("my-signature-clear").addEventListener("click", () => pad && pad.clear());
        document.getElementById("my-signature-form").addEventListener("submit", (event) => {
            if (!pad || pad.points() < 15) {
                event.preventDefault();
                alert("Desenhe a sua assinatura no quadro.");
                return;
            }
            document.getElementById("my-signature-data").value = pad.toPNG();
        });
    })();
</script>

<article class="settings-card">
    <h2>Sessões ativas</h2>
    <p class="form-hint">Aparelhos conectados na sua conta. Cada login vale por 4 horas.</p>

    <div class="session-list">
        <?php foreach($sessions as $session): ?>
            <?php $current = isset($_COOKIE['token']) && hash_equals($session['token'], $_COOKIE['token']); ?>
            <div class="session-item <?php echo $current ? "current" : ""; ?>">
                <div>
                    <strong>IP <?php echo $e($session['ip']); ?></strong>
                    <span>Entrou em <?php echo date("d/m/Y \à\s H:i", strtotime($session['created'])); ?> &middot; expira às <?php echo date("H:i", strtotime($session['expire'])); ?></span>
                </div>
                <?php if($current): ?><span class="tag tag-ok">Este aparelho</span><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if(count($sessions) > 1): ?>
        <div class="settings-actions">
            <button type="button" class="button button-danger" onclick="confirmAndGo({ title: 'Encerrar outras sessões', message: 'Desconectar todos os outros aparelhos da sua conta? Este aparelho continua conectado.', confirmText: 'Encerrar', danger: true }, '<?php echo BASE_URL; ?>/configuracoes/encerrarSessoes')">Encerrar outras sessões</button>
        </div>
    <?php endif; ?>
</article>

<?php require("views/config/bottom.php"); ?>
