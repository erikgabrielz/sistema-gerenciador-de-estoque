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
