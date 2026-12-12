<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>

    <link rel="shortcut icon" href="<?php echo BASE_URL; ?>/assets/media/tool.png" />

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/variables.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/login.css"); ?>">
</head>
<body class="auth-body">
    <noscript><p class="auth-noscript">Você precisa habilitar o JavaScript para acessar o sistema.</p></noscript>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?>">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <main class="auth">
        <div class="auth-brand">
            <div class="auth-logo"><img src="<?php echo BASE_URL; ?>/assets/media/tool.png" alt="" /></div>
            <h1><?php echo APP_NAME; ?></h1>
            <p>Gestão de assistência técnica</p>
        </div>

        <section class="auth-card">
            <h2>Entrar</h2>
            <p class="auth-hint">Use seu usuário (ou e-mail) e senha de acesso.</p>

            <form id="form-login" action="<?php echo BASE_URL."/login/auth"; ?>" method="POST" valid="true" autocomplete="on">
                <label class="auth-label" for="user">Usuário ou e-mail</label>
                <input class="input" type="text" name="user" id="user" placeholder="Seu usuário ou e-mail" value="<?php echo isset($_SESSION['input-name']) ? htmlspecialchars($_SESSION['input-name']) : ""; ?>" maxlength="150" autocomplete="username" autofocus required-input />
                <div class="validate-message" id="user-message"><?php echo isset($_SESSION['user-message']) ? $_SESSION['user-message'] : ""; ?></div>

                <label class="auth-label" for="password">Senha</label>
                <div class="password-field">
                    <input class="input" type="password" name="password" id="password" placeholder="Sua senha" maxlength="72" autocomplete="current-password" required-input />
                    <button type="button" class="password-toggle" aria-label="Mostrar senha" title="Mostrar senha">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
                <div class="validate-message" id="password-message"><?php echo isset($_SESSION['password-message']) ? $_SESSION['password-message'] : ""; ?></div>

                <button class="button auth-submit" type="submit">Entrar</button>
            </form>

            <a class="auth-link" href="/redefinir">Esqueceu a senha?</a>
            <?php if(Setting::get("saas_signup_open", 0) === "1"): ?>
                <a class="auth-link" href="/cadastro">Não tem conta? <strong>Criar conta grátis</strong></a>
            <?php endif; ?>
        </section>

        <p class="auth-footer">&copy; <?php echo date("Y")." ".APP_NAME; ?> · <a href="/ajuda">Manual</a> · <a href="/termos">Termos</a> · <a href="/privacidade">Privacidade</a></p>
    </main>

    <script>
        // Mostrar / esconder a senha
        document.querySelectorAll(".password-toggle").forEach(button => {
            button.addEventListener("click", () => {
                const input = button.parentElement.querySelector("input");
                const show = input.type === "password";
                input.type = show ? "text" : "password";
                button.classList.toggle("active", show);
                button.setAttribute("aria-label", show ? "Esconder senha" : "Mostrar senha");
                input.focus();
            });
        });
    </script>
    <script src="<?php echo Asset::url("/assets/js/ValidateInputs.js"); ?>"></script>
    <script src="<?php echo Asset::url("/assets/js/hideNotifications.js"); ?>"></script>
<script src="<?php echo Asset::url("/assets/js/cookies.js"); ?>"></script>
</body>
</html>
