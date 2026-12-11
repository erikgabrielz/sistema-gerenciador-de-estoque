<?php require("views/login/top.php"); ?>
    <main class="auth legal">
        <section class="auth-card legal-card">
            <h2><?php echo $e($heading); ?></h2>
            <p class="auth-hint">Versão <?php echo Legal::VERSION; ?> · <?php echo $e(APP_NAME); ?></p>
            <?php foreach($sections as $section): ?>
                <h3><?php echo $e(Legal::fill($section[0])); ?></h3>
                <?php foreach($section[1] as $paragraph): ?><p><?php echo $e(Legal::fill($paragraph)); ?></p><?php endforeach; ?>
            <?php endforeach; ?>
            <p class="auth-hint"><a class="auth-link" href="/termos">Termos de uso</a> · <a class="auth-link" href="/privacidade">Privacidade</a> · <a class="auth-link" href="/login">Entrar</a></p>
        </section>
    </main>
    <style>
        .legal .legal-card{ max-width: 760px; width: 100%; }
        .legal h3{ margin: 18px 0 6px; font-size: 11pt; color: #fff; }
        .legal p{ color: #c7c7c7; font-size: 10pt; line-height: 1.6; margin-bottom: 8px; }
        .legal .auth-link{ display: inline; }
    </style>
</body>
</html>
