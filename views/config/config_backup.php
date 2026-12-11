<?php
    $settingsActive = "backup";
    require("views/config/top.php");
    $labels = [
        "clients" => "Clientes", "orders" => "Ordens de serviço", "order_parts" => "Peças das O.S", "order_photos" => "Fotos das O.S",
        "order_history" => "Histórico das O.S", "stock" => "Itens do estoque", "sales" => "Vendas", "products" => "Modelos de celular",
        "brands" => "Marcas", "categories" => "Categorias", "types" => "Tipos", "extras" => "Adicionais", "suppliers" => "Fornecedores",
        "users" => "Usuários", "sessions" => "Sessões", "settings" => "Configurações"
    ];
?>

<article class="settings-card">
    <h2>Exportar os dados da minha loja</h2>
    <p class="form-hint">Baixa um arquivo com todos os dados <strong>da sua loja</strong>: clientes, ordens de serviço, peças, histórico, assinaturas, estoque, vendas, mensagens e configurações. Não inclui dados de outras lojas nem senhas. Serve como cópia de segurança e para atender pedidos de dados (LGPD).</p>
    <div class="backup-box">
        <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M12 12v6M9 15l3 3 3-3"/></svg>
        <div>
            <strong>Arquivo .json</strong>
            <small>Abre em qualquer editor de texto e pode ser importado em outros sistemas.</small>
        </div>
        <a class="button button-primary" href="<?php echo BASE_URL; ?>/configuracoes/exportarDados">Exportar dados</a>
    </div>
</article>

<article class="settings-card">
    <h2>Restaurar os dados da minha loja</h2>
    <p class="form-hint">Carrega um arquivo <strong>.json</strong> gerado em "Exportar dados" e cadastra tudo de novo no sistema. <strong>Os dados atuais da loja são substituídos</strong> pelos do arquivo; antes disso, o sistema guarda uma cópia do que existe hoje. Você confere o conteúdo do arquivo antes de confirmar.</p>
    <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/restaurarDados" enctype="multipart/form-data" class="backup-box">
        <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M12 18v-6M9 15l3-3 3 3"/></svg>
        <div>
            <input class="input" type="file" name="arquivo" accept=".json,application/json" required />
            <small>Limite de envio do servidor: <?php echo htmlspecialchars(ini_get("upload_max_filesize")); ?></small>
        </div>
        <input class="button button-primary" type="submit" value="Conferir arquivo" />
    </form>
</article>

<?php if($_SESSION['level'] == 1): ?>
    <article class="settings-card">
        <h2>Backup completo do sistema <span class="tag tag-warn">administrador</span></h2>
        <p class="form-hint">Gera um arquivo <strong>.sql</strong> com o banco inteiro: <strong>todas as lojas</strong>, usuários e senhas criptografadas. Só você vê esta opção. Guarde em lugar seguro e nunca envie para uma loja.</p>

        <div class="backup-box">
            <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg>
            <div>
                <strong><?php echo array_sum($summary); ?> registros em <?php echo count($summary); ?> tabelas</strong>
                <small>As fotos das O.S e as logos ficam na pasta <code>assets/uploads</code> e não entram neste arquivo: copie essa pasta junto.</small>
            </div>
            <a class="button button-primary" href="<?php echo BASE_URL; ?>/configuracoes/baixarBackup">Baixar backup</a>
        </div>

        <details class="backup-details">
            <summary>Ver o que entra no backup</summary>
            <div class="backup-table">
                <?php foreach($summary as $table => $total): ?>
                    <div><span><?php echo isset($labels[$table]) ? $labels[$table] : $table; ?></span><strong><?php echo $total; ?></strong></div>
                <?php endforeach; ?>
            </div>
        </details>
    </article>

    <article class="settings-card">
        <h2>Como restaurar</h2>
        <ol class="steps">
            <li>Abra o phpMyAdmin (no XAMPP: <code>http://localhost/phpmyadmin</code>).</li>
            <li>Selecione o banco <strong>warehouse</strong> (ou crie um banco vazio com esse nome).</li>
            <li>Vá na aba <strong>Importar</strong>, escolha o arquivo .sql do backup e clique em <strong>Importar</strong>.</li>
        </ol>
        <p class="form-hint">Atenção: restaurar substitui todos os dados atuais pelos do backup.</p>
    </article>
<?php endif; ?>

<?php require("views/config/bottom.php"); ?>
