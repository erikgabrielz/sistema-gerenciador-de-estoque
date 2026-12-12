<?php require("views/login/top.php"); ?>
        <div class="legal">
            <h2><?php echo $e($heading); ?></h2>
            <p class="auth-hint">Versão <?php echo Legal::VERSION; ?> · <?php echo $e(APP_NAME); ?></p>
            <?php foreach($sections as $section): ?>
                <?php $anchor = trim(preg_replace("/[^a-z0-9]+/", "-", strtolower(iconv("UTF-8", "ASCII//TRANSLIT", preg_replace("/^\d+\.\s*/", "", $section[0])))), "-"); ?>
                <h3 id="<?php echo $e(explode("-", $anchor)[0]); ?>"><?php echo $e(Legal::fill($section[0])); ?></h3>
                <?php foreach($section[1] as $paragraph): ?><p><?php echo $e(Legal::fill($paragraph)); ?></p><?php endforeach; ?>
            <?php endforeach; ?>
            <p class="auth-hint"><a class="auth-link" href="/ajuda">Manual de uso</a> · <a class="auth-link" href="/termos">Termos de uso</a> · <a class="auth-link" href="/privacidade">Privacidade</a> · <a class="auth-link" href="/login">Entrar</a></p>
        </div>
        </section>
    </main>
    <style>
        .auth-card:has(.legal){ max-width: 820px; }
        @media (max-width: 560px){ .auth-card:has(.legal){ padding: 20px 16px; } }
        .legal h2{ color: #fff; }
        .legal h3{ scroll-margin-top: 16px; }
        .legal h3{ margin: 18px 0 6px; font-size: 11pt; color: #fff; }
        .legal p{ color: #c7c7c7; font-size: 10pt; line-height: 1.6; margin-bottom: 8px; }
        .legal .auth-link{ display: inline; }
    </style>
<script src="<?php echo Asset::url("/assets/js/cookies.js"); ?>"></script>
</body>
</html>
