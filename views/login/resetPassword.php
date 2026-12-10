<?php require("views/login/top.php"); ?>

<div class="auth-icon">
    <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
</div>

<?php if($sent): ?>

    <h2>Verifique seu e-mail</h2>
    <p class="auth-hint">Se o usuário e o e-mail estiverem corretos, enviamos um link para criar uma senha nova. Ele vale por <?php echo PasswordReset::MINUTES; ?> minutos.</p>
    <p class="auth-hint">Não chegou? Olhe a caixa de spam ou peça de novo em um minuto.</p>

    <a class="button auth-submit" href="/login">Voltar para o login</a>
    <a class="auth-link" href="/redefinir">Pedir outro link</a>

<?php else: ?>

    <h2>Esqueceu a senha?</h2>
    <p class="auth-hint">Informe seu usuário e o e-mail da sua conta. Vamos enviar um link para você criar uma senha nova.</p>

    <?php if(!$smtpReady): ?>
        <div class="auth-notice">O envio de e-mail ainda não foi configurado. O administrador pode configurar em <strong>Configurações → E-mail</strong>.</div>
    <?php endif; ?>

    <form id="form-reset" action="<?php echo BASE_URL; ?>/redefinir/enviar" method="POST" valid="true">
        <label class="auth-label" for="user">Usuário</label>
        <input class="input" type="text" name="user" id="user" placeholder="Seu usuário (4 letras)" value="<?php echo isset($_SESSION['input-name']) ? $e($_SESSION['input-name']) : ""; ?>" maxlength="4" autocomplete="username" autofocus required-input />
        <div class="validate-message" id="user-message"></div>

        <label class="auth-label" for="email">E-mail</label>
        <input class="input" type="email" name="email" id="email" placeholder="email@exemplo.com" value="<?php echo isset($_SESSION['input-email']) ? $e($_SESSION['input-email']) : ""; ?>" maxlength="100" autocomplete="email" required-input />
        <div class="validate-message" id="email-message"></div>

        <button class="button auth-submit" type="submit">Enviar link</button>
    </form>

    <a class="auth-link" href="/login">Lembrei a senha, voltar para o login</a>

    <script src="<?php echo BASE_URL; ?>/assets/js/ValidateInputs.js"></script>

<?php endif; ?>

<?php
    unset($_SESSION['input-email']);
    require("views/login/bottom.php");
?>
