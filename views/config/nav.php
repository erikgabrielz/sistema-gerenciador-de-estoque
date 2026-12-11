<?php
    // Menu lateral das configurações. Defina $settingsActive antes de incluir.
    $settingsMenu = [
        "conta" => ["/configuracoes", "Minha conta", "Nome, e-mail, senha e sessões", '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>'],
        "loja" => ["/configuracoes/loja", "Dados da loja", "Nome, logo e contatos", '<path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v11h16V9"/><path d="M9 20v-6h6v6"/>'],
        "os" => ["/configuracoes/os", "Ordens de serviço", "Prazo, garantia e checklist", '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>'],
        "mensagens" => ["/configuracoes/mensagens", "Mensagens do WhatsApp", "Textos enviados aos clientes", '<path d="M21 12a8 8 0 0 1-11.8 7L4 20l1.1-4.6A8 8 0 1 1 21 12z"/>'],
        "impressao" => ["/configuracoes/impressao", "Impressão", "O que sai na O.S impressa", '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>'],
        "estoque" => ["/configuracoes/estoque", "Estoque e cadastros", "Alertas, marcas e modelos", '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>'],
        "pagamentos" => ["/configuracoes/pagamentos", "Pagamentos e taxas", "Taxas da maquininha e caixa", '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>'],
        "whatsapp" => ["/configuracoes/whatsapp", "WhatsApp", "Conexão e envio automático", '<path d="M21 12a8 8 0 0 1-11.8 7L4 20l1.1-4.6A8 8 0 1 1 21 12z"/><path d="M9 10h.01M12 10h.01M15 10h.01"/>'],
        "email" => ["/configuracoes/email", "E-mail", "Envio do link de nova senha", '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>'],
        "filiais" => ["/filiais", "Filiais", "Unidades da loja", '<path d="M3 21V9l9-6 9 6v12"/><path d="M9 21v-7h6v7"/>'],
        "parcerias" => ["/parcerias", "Parcerias", "Estoque de outras empresas", '<path d="M8 12l3 3 5-6"/><path d="M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0"/>'],
        "plano" => ["/configuracoes/plano", "Plano e módulos", "Assinatura e faturas", '<path d="M12 2l3 6 6 .9-4.5 4.3 1 6.3L12 16.6 6.5 19.5l1-6.3L3 8.9 9 8z"/>'],
        "equipe" => ["/configuracoes/equipe", "Equipe", "Usuários e permissões", '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4-6"/>'],
        "atividades" => ["/configuracoes/atividades", "Atividades", "Quem fez o quê e quando", '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
        "backup" => ["/configuracoes/backup", "Backup", "Cópia do banco de dados", '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 17v3h16v-3"/>']
    ];

    // Cada papel só vê o que pode usar
    $menuPermissions = [
        "loja" => "config_loja", "os" => "config_loja", "mensagens" => "config_loja", "impressao" => "config_loja", "estoque" => "config_loja", "pagamentos" => "config_loja",
        "whatsapp" => "config_integracoes", "email" => "config_integracoes", "equipe" => "equipe", "plano" => "plano", "filiais" => "filiais", "atividades" => "atividades", "backup" => "backup"
    ];
    foreach($menuPermissions as $key => $permission){
        if(!Access::can($permission)){
            unset($settingsMenu[$key]);
        }
    }
    if(isset($_SESSION['level']) && (int) $_SESSION['level'] === 1){
        // O app de remoção de vírus agora é ativado por empresa em Administração > Lojas
        $settingsMenu["admin"] = ["/admin", "Administração", "Lojas, preços e faturas", '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/>'];
    }
?>
<nav class="settings-nav" aria-label="Seções das configurações">
    <?php $navModules = ["whatsapp" => "whatsapp", "mensagens" => "whatsapp", "filiais" => "filiais", "pagamentos" => "financeiro"]; ?>
    <?php foreach($settingsMenu as $key => $item): ?>
        <?php if(isset($navModules[$key]) && !Module::has($navModules[$key])): ?>
            <span class="settings-link settings-locked" aria-disabled="true" title="<?php echo htmlspecialchars("Módulo ".Module::NAMES[$navModules[$key]]." não está ativo"); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $item[3]; ?></svg>
                <span>
                    <strong><?php echo $item[1]; ?> 🔒</strong>
                    <small>Módulo não ativo</small>
                </span>
            </span>
            <?php continue; ?>
        <?php endif; ?>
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
