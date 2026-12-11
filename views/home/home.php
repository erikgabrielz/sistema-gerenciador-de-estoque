<?php
    require_once("views/header.php");
    $logged = isset($_SESSION['user-logged']) && $_SESSION['user-logged'];
?>

<section class="container stock-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1>Estoque</h1>
                <p class="subtitle-muted">Peças e acessórios disponíveis.</p>
            </div>
            <?php if($logged): ?>
                <div class="quick-actions flex wrap">
                    <a class="button button-text button-secondary" href="/database" title="Marcas, categorias, modelos...">Cadastros</a>
                    <?php $partnersCount = count((new Partnership())->received($_SESSION['id'])); ?>
                    <?php if($partnersCount > 0){ ?><a class="button button-text button-secondary" href="/parcerias" title="Estoque que outras empresas liberaram para você">Parceiros (<?php echo $partnersCount; ?>)</a><?php } ?>
                    <?php if(Access::can("estoque_editar") && Branch::multiple()){ ?><a class="button button-text button-secondary" href="/filiais/transferir" title="Mandar peças para outra filial">Transferir</a><?php } ?>
                    <?php if(Access::can("estoque_editar")){ ?><a class="button button-text button-secondary" href="/compras" title="Entrada de mercadoria e lista de reposição">Compras e reposição</a><?php } ?>
                    <?php if(Access::can("estoque_editar")){ ?><a class="button button-text button-primary" href="/home/add">+ Adicionar ao estoque</a><?php } ?>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message']) && $_SESSION['message']['status'] == "success"): ?>
        <article id="home-msg" class="alert-msg success">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php elseif(isset($_SESSION['message']) && !empty($_SESSION['message']) && $_SESSION['message']['status'] == "error"): ?>
        <article id="home-msg" class="alert-msg error">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <?php if($logged): ?>
        <!-- Indicadores (preenchidos pelo getStock.js) -->
        <article class="kpis stock-kpis">
            <div class="kpi"><span class="kpi-label">Itens cadastrados</span><strong id="kpi-items">–</strong><small>tipos de peça</small></div>
            <div class="kpi kpi-green"><span class="kpi-label">Unidades</span><strong id="kpi-units">–</strong><small>no estoque</small></div>
            <div class="kpi kpi-purple"><span class="kpi-label">Valor em estoque</span><strong id="kpi-value">–</strong><small>quantidade × valor</small></div>
            <div class="kpi kpi-red"><span class="kpi-label">Esgotados</span><strong id="kpi-out">–</strong><small id="kpi-low">–</small></div>
        </article>
    <?php endif; ?>

    <article class="stock-toolbar">
        <input class="input" id="search" type="search" placeholder="Buscar por peça, modelo, marca, fornecedor..." />
        <div class="status-filter flex wrap" id="stock-filter">
            <button type="button" class="chip active" data-filter="">Todos <span class="chip-count" id="count-all">0</span></button>
            <button type="button" class="chip" data-filter="available">Em estoque <span class="chip-count" id="count-available">0</span></button>
            <?php if($logged): ?>
                <button type="button" class="chip" data-filter="low">Estoque baixo <span class="chip-count" id="count-low">0</span></button>
            <?php endif; ?>
            <button type="button" class="chip chip-late" data-filter="out">Esgotados <span class="chip-count" id="count-out">0</span></button>
        </div>
    </article>

    <article class="stock-list" id="home-items">
        <div class="item flex center justify">
            <div class="item-desc">
                <h3 id="item-title" class="item-title">Carregando<span id="loading"></span></h3>
            </div>
        </div>
    </article>

    <?php if($logged && $partnersCount > 0): ?>
        <article class="partner-stock-section" id="partner-stock-section">
            <h2>Estoque dos parceiros</h2>
            <p class="subtitle-muted">Somente consulta. Esses itens não entram nas contagens nem podem ser vendidos ou alterados nesta tela.</p>
            <div id="partner-stock-items"><p class="empty">Carregando estoques dos parceiros...</p></div>
        </article>
    <?php endif; ?>
</section>

<script>
    // Limite de "estoque baixo" (Configurações > Estoque)
    const LOW_STOCK_LIMIT = <?php echo $logged ? (int) Setting::get("low_stock_limit") : 1; ?>;
    const STOCK_LOGGED = <?php echo $logged ? "true" : "false"; ?>;
</script>

<?php
    require_once("views/footer.php");
?>
