<?php
    $settingsActive = "modulos";
    require("views/config/top.php");
    $e = function($value){ return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8"); };
?>

<article class="settings-card">
    <h2>Módulo de limpeza Android</h2>
    <p class="form-hint">
        A ativação é manual nesta etapa. O aplicativo desktop consulta o servidor ao entrar e antes de cada operação.
        A data vazia mantém o acesso sem vencimento; use uma data para controlar o período contratado.
    </p>
</article>

<article class="settings-card">
    <?php if(empty($users)): ?>
        <p class="form-hint">Nenhuma conta cadastrada.</p>
    <?php else: ?>
        <div class="module-access-list">
            <?php foreach($users as $row): ?>
                <article class="module-access-row">
                    <div class="module-access-account">
                        <strong><?php echo $e($row['name']); ?></strong>
                        <small><?php echo $e($row['user']); ?> &middot; <?php echo $e($row['email']); ?></small>
                        <?php if((int) $row['account_status'] !== 1): ?><small class="text-error">Conta desativada</small><?php endif; ?>
                        <?php if(!empty($row['device_bound_at'])): ?>
                            <small class="device-access">
                                PC vinculado: <strong><?php echo $e($row['device_name']); ?></strong>
                                desde <?php echo date("d/m/Y", strtotime($row['device_bound_at'])); ?>
                                <?php if(!empty($row['device_last_used_at'])): ?>
                                    &middot; último acesso <?php echo date("d/m/Y H:i", strtotime($row['device_last_used_at'])); ?>
                                <?php endif; ?>
                            </small>
                            <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvarModuloAndroid"
                                onsubmit="return confirm('Liberar o computador vinculado? A conta poderá ativar o módulo em outro PC.');">
                                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                                <input type="hidden" name="user_id" value="<?php echo (int) $row['id']; ?>" />
                                <input type="hidden" name="action" value="release_device" />
                                <button class="button button-secondary" type="submit">Liberar PC vinculado</button>
                            </form>
                        <?php else: ?>
                            <small>Sem computador vinculado</small>
                        <?php endif; ?>
                    </div>
                    <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvarModuloAndroid" class="module-access-form">
                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                        <input type="hidden" name="user_id" value="<?php echo (int) $row['id']; ?>" />
                        <label class="switch-row">
                            <span><strong>Módulo ativo</strong></span>
                            <input type="checkbox" class="switch" name="active" value="1" <?php echo !empty($row['active']) ? "checked" : ""; ?> />
                        </label>
                        <label class="label" for="expires-<?php echo (int) $row['id']; ?>">Válido até (vazio = sem vencimento)</label>
                        <input
                            class="input"
                            type="date"
                            name="expires_on"
                            id="expires-<?php echo (int) $row['id']; ?>"
                            value="<?php echo !empty($row['expires_at']) ? $e(date("Y-m-d", strtotime($row['expires_at']))) : ""; ?>"
                        />
                        <button class="button button-secondary" type="submit">Salvar</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</article>

<?php require("views/config/bottom.php"); ?>
