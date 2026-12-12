<?php
    $settingsActive = "antivirus";
    require("views/config/top.php");
    $e = function($v){ return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8"); };
    $state = $module ? $module['state'] : "";
    $stateText = ["ativo" => "Ativo", "cortesia" => "Ativo (cortesia)", "teste" => "Em teste até ".($module && $module['trial_until'] ? date("d/m/Y", strtotime($module['trial_until'])) : "")][$state] ?? ($isAdmin ? "Liberado (administrador)" : "Ativo");
    $expires = $device && !empty($device['expires_at']) ? date("d/m/Y", strtotime($device['expires_at'])) : "";
?>

<article class="settings-card">
    <div class="settings-card-header">
        <div>
            <h2>App de remoção de vírus</h2>
            <p class="form-hint">Programa para Windows que limpa celulares Android conectados no computador da loja.</p>
        </div>
        <span class="tag tag-ok"><?php echo $e($stateText); ?></span>
    </div>

    <div class="finance-lines antivirus-lines">
        <div><span>Como entrar no app</span><strong>botão "Entrar pelo navegador"</strong></div>
        <div><span>Licença no computador</span><strong>renovada a cada <?php echo (int) ModuleAccess::LICENSE_DAYS; ?> dias pelo navegador</strong></div>
        <div><span>Acesso válido até</span><strong><?php echo $expires ?: "enquanto o módulo estiver ativo"; ?></strong></div>
    </div>
</article>

<article class="settings-card">
    <h2>Instalar o app no computador</h2>
    <?php if($installer): ?>
        <p class="form-hint">Baixe o instalador no computador da loja (Windows), abra o arquivo e clique em "Entrar pelo navegador": o sistema abre no navegador, você entra com a sua conta e confirma "Liberar". Se o Windows mostrar um aviso de segurança, clique em "Mais informações" e depois em "Executar assim mesmo".</p>
        <div class="settings-actions antivirus-download">
            <a class="button button-primary" href="<?php echo BASE_URL; ?>/configuracoes/baixarAntivirus"<?php echo empty($installer['link']) ? " download" : ' target="_blank" rel="noopener"'; ?>>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 17v3h16v-3"/></svg>
                Baixar o app (Windows)
            </a>
            <small>AssistenteLimpezaAndroid.exe<?php if(empty($installer['link'])): ?> · <?php echo number_format($installer['size'] / 1048576, 1, ",", "."); ?> MB · versão de <?php echo date("d/m/Y", $installer['date']); ?><?php else: ?> · cerca de 35 MB<?php endif; ?></small>
        </div>
    <?php else: ?>
        <p class="form-hint">O instalador ainda não está disponível no servidor. Fale com o suporte.</p>
    <?php endif; ?>
</article>

<article class="settings-card">
    <h2>Computador vinculado</h2>
    <?php if($device && !empty($device['device_name'])): ?>
        <div class="finance-lines antivirus-lines">
            <div><span>Computador</span><strong><?php echo $e($device['device_name']); ?></strong></div>
            <div><span>Vinculado em</span><strong><?php echo date("d/m/Y", strtotime($device['device_bound_at'])); ?></strong></div>
            <div><span>Último uso</span><strong><?php echo $device['device_last_used_at'] ? date("d/m/Y H:i", strtotime($device['device_last_used_at'])) : "–"; ?></strong></div>
        </div>
        <p class="form-hint">O app funciona em um computador por vez. Para usar em outro, peça a troca: depois da liberação, é só entrar no app no computador novo.</p>

        <?php if($swapRequested): ?>
            <p class="form-hint"><span class="tag tag-warn">Troca pedida em <?php echo date("d/m/Y H:i", strtotime($swapRequested)); ?></span> aguardando liberação.</p>
            <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/cancelarTrocaComputador" class="antivirus-swap" onsubmit="return confirm('Cancelar o pedido de troca? O app continua no computador atual.')">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                <button class="button button-secondary" type="submit">Cancelar pedido de troca</button>
            </form>
        <?php else: ?>
            <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/pedirTrocaComputador" class="antivirus-swap" onsubmit="return confirm('Pedir a troca do computador do app?')">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                <label class="label" for="swap-reason">Motivo (opcional)</label>
                <input class="input" type="text" id="swap-reason" name="reason" maxlength="150" placeholder="Ex.: computador novo, formatei o PC..." />
                <button class="button button-secondary" type="submit">Pedir troca de computador</button>
            </form>
        <?php endif; ?>
    <?php else: ?>
        <p class="form-hint">Nenhum computador vinculado ainda. O primeiro computador liberado pelo navegador (pelo dono ou gerente) fica vinculado à loja.</p>
    <?php endif; ?>
</article>

<?php require("views/config/bottom.php"); ?>
