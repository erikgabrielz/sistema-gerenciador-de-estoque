<?php require("views/login/top.php"); $o = function($k) use ($old, $e){ return isset($old[$k]) ? $e($old[$k]) : ""; }; ?>
    <main class="auth signup">
        <div class="auth-brand">
            <p>Gestão de assistência técnica</p>
            <h1>Crie a conta da sua loja</h1>
            <ul class="signup-perks">
                <li><strong>Grátis para sempre:</strong> ordens de serviço, clientes, equipe e cadastros.</li>
                <li><strong><?php echo (int) $trialDays; ?> dias de teste</strong> de todos os módulos: <?php echo $e(implode(", ", array_column($modules, "name"))); ?>.</li>
                <li>Sem cartão de crédito. Depois do teste, você escolhe só o que usar.</li>
            </ul>
        </div>

        <section class="auth-card">
            <h2>Criar conta grátis</h2>
            <form action="/cadastro/salvar" method="POST" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off" /></div>

                <label class="auth-label" for="store">Nome da loja</label>
                <input class="input" id="store" name="store" maxlength="80" required value="<?php echo $o("store"); ?>" placeholder="Ex.: Cell Center" />

                <label class="auth-label" for="name">Seu nome</label>
                <input class="input" id="name" name="name" maxlength="50" required value="<?php echo $o("name"); ?>" autocomplete="name" />

                <label class="auth-label" for="email">E-mail</label>
                <input class="input" type="email" id="email" name="email" maxlength="100" required value="<?php echo $o("email"); ?>" autocomplete="email" />

                <label class="auth-label" for="phone">WhatsApp da loja</label>
                <input class="input" type="tel" id="phone" name="phone" maxlength="20" value="<?php echo $o("phone"); ?>" placeholder="(41) 99999-9999" />

                <label class="auth-label" for="user">Usuário para entrar</label>
                <input class="input" id="user" name="user" maxlength="30" required value="<?php echo $o("user"); ?>" placeholder="ex.: cellcenter" autocomplete="username" />

                <label class="auth-label" for="password">Senha</label>
                <input class="input" type="password" id="password" name="password" maxlength="72" required autocomplete="new-password" placeholder="8+ caracteres, com letras e números" />
                <label class="auth-label" for="confirm">Repita a senha</label>
                <input class="input" type="password" id="confirm" name="confirm" maxlength="72" required autocomplete="new-password" />

                <label class="signup-terms">
                    <input type="checkbox" name="terms" value="1" required />
                    <span>Li e aceito os <a href="/termos" target="_blank">Termos de uso</a> e a <a href="/privacidade" target="_blank">Política de privacidade</a>.</span>
                </label>

                <button class="button auth-submit" type="submit">Criar conta</button>
            </form>
            <a class="auth-link" href="/login">Já tenho conta · Entrar</a>
        </section>
        <p class="auth-footer">&copy; <?php echo date("Y")." ".APP_NAME; ?></p>
    </main>
    <style>
        .signup .auth-brand h1{ color: #fff; font-size: 20pt; margin: 6px 0 12px; }
        .signup-perks{ list-style: none; display: flex; flex-direction: column; gap: 8px; color: #c7c7c7; font-size: 10pt; max-width: 420px; }
        .signup-perks strong{ color: #fff; }
        .signup-terms{ display: flex; gap: 8px; align-items: flex-start; margin: 14px 0 4px; color: #c7c7c7; font-size: 9.5pt; cursor: pointer; }
        .signup-terms a{ color: #93c5fd; }
        .signup-terms input{ margin-top: 3px; }
    </style>
    <script src="<?php echo Asset::url("/assets/js/hideNotifications.js"); ?>"></script>
<script src="<?php echo Asset::url("/assets/js/cookies.js"); ?>"></script>
</body>
</html>
