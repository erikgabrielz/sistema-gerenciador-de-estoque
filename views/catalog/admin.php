<?php
    require_once("views/header.php");
    $e = function($v){ return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8"); };
    $pending = count($suggestions);
    $activeGlobals = array_filter($globals, function($row){ return $row['active'] == 1; });
?>

<section class="container catalog-page">
    <article class="title-container client-title">
        <div class="flex justify center title wrap">
            <div>
                <h1>Catálogo padrão</h1>
                <p class="subtitle-muted">Itens que todas as lojas usam. Só o administrador do sistema altera.</p>
            </div>
            <a class="label-link" href="/database">&larr; Cadastros da minha loja</a>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?>">
            <div><?php echo $e($_SESSION['message']['text']); unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <nav class="report-tabs catalog-tabs">
        <?php foreach(TABLES as $i => $name): ?>
            <a class="<?php echo $name == $table ? "active" : ""; ?>" href="/catalogo/index/<?php echo $name; ?>"><?php echo TABLES_PT[$i]; ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if($pending > 0): ?>
        <article class="settings-card catalog-card">
            <h2>Sugestões das lojas <span class="tag tag-warn"><?php echo $pending; ?></span></h2>
            <div class="catalog-list">
                <?php foreach($suggestions as $item): ?>
                    <div class="catalog-row">
                        <div>
                            <strong><?php echo $e($item['current']); ?> &rarr; <?php echo $e($item['suggestion']); ?></strong>
                            <small><?php echo $e(TABLES_PT[array_search(array_search($item['table_name'], Catalog::CLASSES), TABLES)]); ?> &middot; sugerido por <?php echo $e($item['store'] ?: "loja ".$item['user_id']); ?> em <?php echo date("d/m/Y", strtotime($item['created'])); ?></small>
                        </div>
                        <div class="catalog-actions">
                            <a class="button button-primary button-text" href="/catalogo/sugestao/<?php echo (int) $item['id']; ?>/aplicar">Aplicar</a>
                            <a class="button button-secondary button-text" href="/catalogo/sugestao/<?php echo (int) $item['id']; ?>/recusar">Recusar</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>
    <?php endif; ?>

    <article class="settings-card catalog-card">
        <div class="settings-card-header">
            <div>
                <h2><?php echo $e($label); ?> no catálogo padrão</h2>
                <p class="form-hint"><?php echo count($activeGlobals); ?> ativo(s). Renomear vale para todas as lojas. Desativar tira das listas de cadastro, mas O.S e estoque antigos continuam com o nome.</p>
            </div>
        </div>

        <form class="db-add" method="POST" action="/catalogo/adicionar/<?php echo $table; ?>">
            <input class="input" type="text" name="value" maxlength="<?php echo databaseController::MAX_LENGTH[$table]; ?>" placeholder="Adicionar ao catálogo padrão..." required />
            <button class="button button-primary" type="submit">Adicionar</button>
        </form>

        <input class="input catalog-search" type="search" placeholder="Buscar" data-filter-list="globals" />

        <div class="catalog-list" id="globals">
            <?php foreach($globals as $item): ?>
                <div class="catalog-row <?php echo $item['active'] ? "" : "inactive"; ?>" data-name="<?php echo $e(mb_strtolower($item['value'])); ?>">
                    <div>
                        <strong><?php echo $e($item['value']); ?><?php echo $item['active'] ? "" : ' <span class="tag">desativado</span>'; ?></strong>
                        <small><?php echo (int) $item['used']; ?> registro(s) em <?php echo (int) $item['stores']; ?> loja(s)<?php echo $item['hidden_by'] > 0 ? " · oculto por ".(int) $item['hidden_by']." loja(s)" : ""; ?></small>
                    </div>
                    <div class="catalog-actions">
                        <button type="button" class="icon-button" title="Renomear" onclick="catalogRename(<?php echo (int) $item['id']; ?>, <?php echo $e(json_encode($item['value'])); ?>)">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                        </button>
                        <button type="button" class="icon-button" title="Juntar com outro item (duplicado)" onclick="catalogMerge(<?php echo (int) $item['id']; ?>, <?php echo $e(json_encode($item['value'])); ?>)">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6l4-4 4 4M12 2v10M6 22l6-10 6 10"/></svg>
                        </button>
                        <a class="button button-secondary button-text" href="/catalogo/ativar/<?php echo $table; ?>/<?php echo (int) $item['id']; ?>/<?php echo $item['active'] ? "0" : "1"; ?>"><?php echo $item['active'] ? "Desativar" : "Ativar"; ?></a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </article>

    <article class="settings-card catalog-card">
        <h2>Criados pelas lojas</h2>
        <p class="form-hint">Itens que as lojas cadastraram por conta própria, agrupados pelo nome (sem diferenciar maiúsculas e acentos). <strong>Promover</strong> cria o item no catálogo, passa o estoque e as O.S dessas lojas para ele e apaga as cópias.</p>

        <?php if(empty($groups)): ?>
            <p class="empty">Nenhuma loja criou itens próprios nesta lista.</p>
        <?php else: ?>
            <div class="catalog-list">
                <?php foreach($groups as $group): ?>
                    <form class="catalog-row" method="POST" action="/catalogo/promover/<?php echo $table; ?>">
                        <div>
                            <strong><?php echo $e($group['name']); ?> <span class="tag <?php echo count($group['stores']) > 1 ? "tag-warn" : ""; ?>"><?php echo count($group['stores']); ?> loja(s)</span></strong>
                            <small>
                                <?php echo $e(implode(", ", array_unique($group['names']))); ?> &middot; <?php echo (int) $group['used']; ?> registro(s)
                                &middot; <?php echo $e(implode(", ", $group['stores'])); ?>
                                <?php if($group['global']): ?><br><span class="text-ok">Já existe no catálogo como "<?php echo $e($group['global']['value']); ?>"</span><?php endif; ?>
                            </small>
                        </div>
                        <div class="catalog-actions">
                            <input type="hidden" name="ids" value="<?php echo implode(",", $group['ids']); ?>" />
                            <?php if($group['global']): ?>
                                <input type="hidden" name="name" value="<?php echo $e($group['global']['value']); ?>" />
                                <button class="button button-primary button-text" type="submit">Unificar com o catálogo</button>
                            <?php else: ?>
                                <input class="input catalog-name" type="text" name="name" value="<?php echo $e($group['name']); ?>" maxlength="<?php echo databaseController::MAX_LENGTH[$table]; ?>" aria-label="Nome no catálogo" />
                                <button class="button button-primary button-text" type="submit">Promover</button>
                            <?php endif; ?>
                        </div>
                    </form>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>
</section>

<script>
    const CATALOG_TABLE = <?php echo json_encode($table); ?>;
    const CATALOG_GLOBALS = <?php echo json_encode(array_map(function($row){ return ["id" => (int) $row['id'], "value" => $row['value']]; }, array_values($activeGlobals)), JSON_UNESCAPED_UNICODE); ?>;

    // Formulário simples num modal, enviado por POST
    const catalogForm = (title, action, fields, submitText) => {
        const modal = openModal({
            title,
            html: `<form class="quick-form" method="POST" action="${action}">${fields}
                <div class="modal-actions">
                    <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
                    <button type="submit" class="button button-primary">${submitText}</button>
                </div></form>`
        });
        modal.body.querySelector("[data-cancel]").addEventListener("click", modal.close);
        modal.body.querySelector("input, select")?.focus();
        return modal;
    };

    function catalogRename(id, value) {
        const modal = catalogForm("Renomear item do catálogo", `/catalogo/renomear/${CATALOG_TABLE}/${id}`, `
            <p class="form-hint">O novo nome aparece para todas as lojas, inclusive nas O.S e no estoque antigos.</p>
            <label class="label">Nome</label>
            <input class="input" type="text" name="value" required />`, "Salvar");
        modal.body.querySelector("input").value = value;
    }

    function catalogMerge(id, value) {
        const options = CATALOG_GLOBALS.filter(item => item.id !== id)
            .map(item => `<option value="${item.id}">${modalUtils.escape(item.value)}</option>`).join("");

        catalogForm(`Juntar "${value}"`, `/catalogo/juntar/${CATALOG_TABLE}/${id}`, `
            <p class="form-hint">Use quando o mesmo item está duplicado no catálogo. Tudo que usa "${modalUtils.escape(value)}" passa para o item escolhido e "${modalUtils.escape(value)}" é apagado.</p>
            <label class="label">Juntar em</label>
            <select class="input" name="into" required><option value="">Selecione</option>${options}</select>`, "Juntar");
    }

    // Busca na lista do catálogo
    document.querySelectorAll("[data-filter-list]").forEach(input => {
        input.addEventListener("input", () => {
            const term = input.value.trim().toLowerCase();
            document.querySelectorAll(`#${input.dataset.filterList} .catalog-row`).forEach(row => {
                row.hidden = term !== "" && !row.dataset.name.includes(term);
            });
        });
    });
</script>

<?php require_once("views/footer.php"); ?>
