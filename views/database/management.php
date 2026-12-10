<?php
    $settingsActive = "estoque";
    require("views/config/top.php");
    $first = array_key_first($tables);
?>

<article class="settings-card db-card">
    <div class="settings-card-title">
        <div>
            <h2>Cadastros auxiliares</h2>
            <p class="form-hint">Listas usadas no cadastro do estoque e das ordens de serviço. Os itens com <span class="db-lock-inline">🔒</span> são do <strong>catálogo padrão</strong>, compartilhado por todas as lojas: você pode usar, ocultar ou sugerir uma correção. Os que você adiciona ficam só na sua loja.</p>
        </div>
        <div class="db-links">
            <?php if($isAdmin): ?><a class="label-link" href="/catalogo">Administrar catálogo padrão &rarr;</a><?php endif; ?>
            <a class="label-link" href="/configuracoes/estoque">&larr; Estoque e cadastros</a>
        </div>
    </div>

    <nav class="db-tabs" id="db-tabs" role="tablist">
        <?php foreach($tables as $table => $info): ?>
            <button type="button" class="db-tab <?php echo $table == $first ? "active" : ""; ?>" data-table="<?php echo $table; ?>" role="tab">
                <?php echo $info['label']; ?>
                <span class="chip-count" data-count="<?php echo $table; ?>"><?php echo count($info['items']); ?></span>
            </button>
        <?php endforeach; ?>
    </nav>

    <form class="db-add" id="db-add" autocomplete="off">
        <input class="input" type="text" id="db-add-input" placeholder="Adicionar..." />
        <button class="button button-primary" type="submit">Adicionar</button>
    </form>
    <div class="validate-message" id="db-message"></div>

    <div class="db-toolbar">
        <input class="input" type="search" id="db-search" placeholder="Buscar nesta lista" />
        <span class="details-muted" id="db-summary"></span>
    </div>

    <div class="status-filter db-filter" id="db-filter">
        <button type="button" class="chip active" data-filter="">Todos</button>
        <button type="button" class="chip" data-filter="global">Catálogo padrão</button>
        <button type="button" class="chip" data-filter="own">Da minha loja</button>
        <button type="button" class="chip" data-filter="hidden">Ocultos</button>
    </div>

    <div class="db-list" id="db-list"></div>
</article>

<script>
    // Dados de todas as tabelas: { Brand: { label, max, items: [{ id, value, used }] }, ... }
    const DB_TABLES = <?php echo json_encode($tables, JSON_UNESCAPED_UNICODE); ?>;
    const DB_IS_ADMIN = <?php echo $isAdmin ? "true" : "false"; ?>;
</script>

<?php require("views/config/bottom.php"); ?>
