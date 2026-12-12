<?php require("views/admin/top.php"); $c = $config; ?>
    <div class="finance-grid">
        <article class="panel">
            <h2>Assinatura</h2>
            <form method="POST" action="/admin/salvarConfig" class="caixa-form">
                <?php echo $csrf; ?>
                <div class="cash-two">
                    <div><label class="label">Dias de teste grátis</label><input class="input" type="number" name="saas_trial_days" min="0" max="90" value="<?php echo (int) $c['saas_trial_days']; ?>" /></div>
                    <div><label class="label">Dia de cobrança (1 a 28)</label><input class="input" type="number" name="saas_billing_day" min="1" max="28" value="<?php echo (int) $c['saas_billing_day']; ?>" /></div>
                    <div><label class="label">Prazo da fatura de ativação (dias)</label><input class="input" type="number" name="saas_due_days" min="0" max="30" value="<?php echo (int) $c['saas_due_days']; ?>" /></div>
                    <div><label class="label">Tolerância antes de bloquear (dias)</label><input class="input" type="number" name="saas_grace_days" min="0" max="60" value="<?php echo (int) $c['saas_grace_days']; ?>" /></div>
                </div>
                <label class="label">Sua chave Pix (aparece na fatura da loja)</label>
                <input class="input" name="saas_pix_key" value="<?php echo $e($c['saas_pix_key']); ?>" maxlength="120" />
                <label class="label">Instruções de pagamento</label>
                <textarea class="input textarea" name="saas_pay_instructions" rows="3" maxlength="600"><?php echo $e($c['saas_pay_instructions']); ?></textarea>
                <label class="label">Seu WhatsApp para comprovantes (com DDD)</label>
                <input class="input" name="saas_whatsapp" value="<?php echo $e($c['saas_whatsapp']); ?>" placeholder="5541999999999" />
                <h3 class="panel-subtitle">Quem oferece o sistema (aparece nos Termos e na Privacidade)</h3>
                <div class="cash-two">
                    <div><label class="label">Nome / razão social</label><input class="input" name="saas_company_name" value="<?php echo $e($c['saas_company_name']); ?>" maxlength="120" /></div>
                    <div><label class="label">CPF ou CNPJ</label><input class="input" name="saas_company_doc" value="<?php echo $e($c['saas_company_doc']); ?>" maxlength="30" /></div>
                    <div><label class="label">E-mail de contato / privacidade</label><input class="input" name="saas_company_email" value="<?php echo $e($c['saas_company_email']); ?>" maxlength="120" /></div>
                    <div><label class="label">Cidade/UF (foro)</label><input class="input" name="saas_company_city" value="<?php echo $e($c['saas_company_city']); ?>" maxlength="80" /></div>
                </div>
                <h3 class="panel-subtitle">App de remoção de vírus</h3>
                <label class="label" for="antivirus_download_url">Link de download do instalador (.exe)</label>
                <input class="input" type="url" id="antivirus_download_url" name="antivirus_download_url" value="<?php echo $e($c['antivirus_download_url']); ?>" maxlength="500" placeholder="https://drive.google.com/uc?export=download&id=..." />
                <small class="form-hint">A hospedagem gratuita apaga arquivos acima de 10 MB e o app tem cerca de 35 MB. Envie o AssistenteLimpezaAndroid.exe para o Google Drive (ou GitHub, Dropbox), compartilhe como "qualquer pessoa com o link" e cole aqui. O botão de baixar só aparece para lojas com o módulo ativo; sem pagar, o app não libera (licença presa ao computador).</small>
                <label class="switch-row"><span><strong>Cadastro de lojas aberto</strong><small>Mostra "Criar conta grátis" no login e libera a página /cadastro.</small></span><input type="checkbox" class="switch" name="saas_signup_open" value="1" <?php echo $c['saas_signup_open'] === "1" ? "checked" : ""; ?> /></label>
                <button class="button button-primary" type="submit">Salvar</button>
            </form>
        </article>

        <article class="panel">
            <h2>Backup automático</h2>
            <?php if($backup): ?>
                <p>Último: <strong><?php echo date("d/m/Y H:i", strtotime($backup['date'])); ?></strong> · <?php echo $e($backup['file']); ?> (<?php echo number_format($backup['size'] / 1024, 0, ",", "."); ?> KB) · <?php echo (int) $backup['kept']; ?> cópia(s) guardadas em <code><?php echo $e($backup['dir']); ?></code></p>
            <?php else: ?>
                <p class="negative">Nenhum backup automático feito ainda.</p>
            <?php endif; ?>
            <ol class="steps">
                <li><strong>No Windows (XAMPP):</strong> abra o Agendador de Tarefas → Criar tarefa básica → Diariamente às 03:00 → Iniciar programa → <code>C:\xampp\htdocs\scripts\backup-diario.bat</code>.</li>
                <li><strong>Na VPS (Linux):</strong> <code>crontab -e</code> e adicione <code>0 3 * * * php /var/www/html/scripts/backup.php</code>.</li>
                <li>O script também gera as faturas do mês e atualiza a liberação do app de vírus.</li>
                <li>Copie a pasta de backups para fora do computador (Google Drive, HD externo) pelo menos uma vez por semana.</li>
            </ol>
        </article>
    </div>
</section>
<?php require_once("views/footer.php"); ?>
