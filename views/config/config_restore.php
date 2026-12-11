<?php
    $settingsActive = "backup";
    require("views/config/top.php");
    $e = function($v){ return htmlspecialchars((string) $v); };
    $when = strtotime($gerado_em);
?>

<article class="settings-card">
    <h2>Restaurar backup da loja <span class="tag tag-warn">confira antes</span></h2>
    <p class="form-hint">
        Arquivo gerado em <strong><?php echo $when ? date("d/m/Y \à\s H:i", $when) : $e($gerado_em); ?></strong>
        <?php if($loja !== ""): ?> da conta <strong><?php echo $e($loja); ?></strong><?php endif; ?>.
    </p>

    <?php if($other_store): ?>
        <p class="form-hint"><strong>Atenção:</strong> este arquivo foi exportado de outra conta. Os dados dele vão entrar nesta loja.</p>
    <?php endif; ?>

    <div class="backup-table">
        <?php foreach($resumo as $label => $total): ?>
            <div><span><?php echo $e($label); ?></span><strong><?php echo (int) $total; ?></strong></div>
        <?php endforeach; ?>
    </div>

    <p class="form-hint">Ao confirmar, <strong>clientes, O.S, estoque, caixa, PDV, compras, pagamentos e fluxo de caixa atuais da loja são apagados</strong> e substituídos pelos do arquivo. As configurações do arquivo também voltam. Equipe, senhas, plano e parcerias não mudam. Uma cópia dos dados de agora fica salva na pasta de backups do servidor. Se algo der errado no meio, nada é alterado.</p>

    <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/confirmarRestauracao">
        <input type="hidden" name="csrf" value="<?php echo $e($csrf); ?>" />
        <div class="form-grid">
            <div>
                <label class="label" for="restore-confirm">Digite RESTAURAR para confirmar</label>
                <input class="input" type="text" name="confirmacao" id="restore-confirm" autocomplete="off" required pattern="RESTAURAR" />
            </div>
            <div>
                <label class="label" for="restore-pass">Sua senha</label>
                <input class="input" type="password" name="senha" id="restore-pass" autocomplete="current-password" required />
            </div>
        </div>
        <div class="settings-actions">
            <a class="button" href="<?php echo BASE_URL; ?>/configuracoes/backup">Cancelar</a>
            <input class="button button-danger" type="submit" value="Restaurar backup" />
        </div>
    </form>
</article>

<?php require("views/config/bottom.php"); ?>
