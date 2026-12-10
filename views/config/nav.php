<?php
    // Menu lateral das configurações. Defina $settingsActive antes de incluir.
    $settingsMenu = [
        "conta" => ["/configuracoes", "Minha conta", "Nome, e-mail, senha e sessões", '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>'],
        "loja" => ["/configuracoes/loja", "Dados da loja", "Nome, logo e contatos", '<path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v11h16V9"/><path d="M9 20v-6h6v6"/>'],
        "os" => ["/configuracoes/os", "Ordens de serviço", "Prazo, garantia e checklist", '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>'],
        "mensagens" => ["/configuracoes/mensagens", "Mensagens do WhatsApp", "Textos enviados aos clientes", '<path d="M21 12a8 8 0 0 1-11.8 7L4 20l1.1-4.6A8 8 0 1 1 21 12z"/>'],
        "impressao" => ["/configuracoes/impressao", "Impressão", "O que sai na O.S impressa", '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>'],
        "estoque" => ["/configuracoes/estoque", "Estoque e cadastros", "Alertas, marcas e modelos", '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>'],
        "whatsapp" => ["/configuracoes/whatsapp", "WhatsApp", "Conexão e envio automático", '<path d="M21 12a8 8 0 0 1-11.8 7L4 20l1.1-4.6A8 8 0 1 1 21 12z"/><path d="M9 10h.01M12 10h.01M15 10h.01"/>'],
        "email" => ["/configuracoes/email", "E-mail", "Envio do link de nova senha", '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>'],
        "backup" => ["/configuracoes/backup", "Backup", "Cópia do banco de dados", '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 17v3h16v-3"/>']
    ];
    if(isset($_SESSION['level']) && (int) $_SESSION['level'] === 1){
        $settingsMenu["modulos"] = ["/configuracoes/modulos", "Módulos e acessos", "Ativar módulos nas contas", '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 9h8M8 13h5"/>'];
    }
?>
<nav class="settings-nav" aria-label="Seções das configurações">
    <?php foreach($settingsMenu as $key => $item): ?>
        <a class="settings-link <?php echo $settingsActive == $key ? "active" : ""; ?>" href="<?php echo $item[0]; ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $item[3]; ?></svg>
            <span>
                <strong><?php echo $item[1]; ?></strong>
                <small><?php echo $item[2]; ?></small>
            </span>
        </a>
    <?php endforeach; ?>

    <a class="settings-link settings-logout" href="<?php echo BASE_URL; ?>/login/logout">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
        <span><strong>Sair</strong></span>
    </a>
</nav>
