<?php require("views/login/top.php"); ?>

<?php if(!$account): ?>

    <div class="auth-icon">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
    </div>
    <h2>Link inválido ou expirado</h2>
    <p class="auth-hint">Este link já foi usado ou passou do prazo de <?php echo PasswordReset::MINUTES; ?> minutos. Peça um novo para continuar.</p>

    <a class="button auth-submit" href="/redefinir">Pedir novo link</a>
    <a class="auth-link" href="/login">Voltar para o login</a>

<?php else: ?>

    <div class="auth-icon">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.6 7.6a5.5 5.5 0 1 1-7.8 7.8 5.5 5.5 0 0 1 7.8-7.8zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
    </div>
    <h2>Criar nova senha</h2>
    <p class="auth-hint">Conta: <strong><?php echo $e($account['name']); ?></strong> (<?php echo $e($account['user']); ?>). A senha precisa ter pelo menos 8 caracteres, com letras e números.</p>

    <form id="form-new-password" action="<?php echo BASE_URL; ?>/redefinir/salvar" method="POST" novalidate>
        <input type="hidden" name="token" value="<?php echo $e($token); ?>" />

        <label class="auth-label" for="password">Nova senha</label>
        <div class="password-field">
            <input class="input" type="password" name="password" id="password" placeholder="Mínimo 8, com letras e números" maxlength="72" autocomplete="new-password" autofocus />
            <button type="button" class="password-toggle" aria-label="Mostrar senha" title="Mostrar senha">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
        </div>
        <div class="validate-message" id="password-message"></div>

        <label class="auth-label" for="confirm-password">Confirme a nova senha</label>
        <div class="password-field">
            <input class="input" type="password" name="confirm-password" id="confirm-password" placeholder="Repita a senha" maxlength="72" autocomplete="new-password" />
            <button type="button" class="password-toggle" aria-label="Mostrar senha" title="Mostrar senha">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
        </div>
        <div class="validate-message" id="confirm-password-message"></div>

        <button class="button auth-submit" type="submit">Salvar nova senha</button>
    </form>

    <script>
        // Confere antes de enviar: mínimo 8 com letra e número, e as duas iguais
        document.getElementById("form-new-password").addEventListener("submit", event => {
            const password = document.getElementById("password");
            const confirm = document.getElementById("confirm-password");
            const passwordMsg = document.getElementById("password-message");
            const confirmMsg = document.getElementById("confirm-password-message");

            passwordMsg.textContent = password.value.length < 8 ? "A senha precisa ter pelo menos 8 caracteres." : (!/[A-Za-zÀ-ÿ]/.test(password.value) || !/\d/.test(password.value) ? "Use letras e números na senha." : "");
            confirmMsg.textContent = confirm.value !== password.value ? "As senhas não conferem." : "";

            password.classList.toggle("input-invalid", passwordMsg.textContent !== "");
            confirm.classList.toggle("input-invalid", confirmMsg.textContent !== "");

            if (passwordMsg.textContent || confirmMsg.textContent) {
                event.preventDefault();
            }
        });
    </script>

<?php endif; ?>

<?php require("views/login/bottom.php"); ?>
