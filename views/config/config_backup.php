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

<?php if($_SESSION['level'] != 1): ?>
    <article class="settings-card">
        <h2>Backup</h2>
        <p class="form-hint">Somente o administrador do sistema pode baixar o backup do banco de dados. Peça para ele fazer a cópia.</p>
    </article>
<?php else: ?>
    <article class="settings-card">
        <h2>Baixar backup do banco de dados</h2>
        <p class="form-hint">Gera um arquivo <strong>.sql</strong> com todos os dados do sistema (clientes, O.S, estoque, vendas, configurações). Guarde em um lugar seguro, como um pen drive ou o Google Drive.</p>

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
