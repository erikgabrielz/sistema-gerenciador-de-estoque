<?php
    require_once("views/header.php");
?>

<section class="container">
    <article class="title-container">
        <div class="flex justify center title">
            <h1>Ordens de Serviço</h1>
            <a href="/servicos/newOrder" title="Nova ordem de serviço"><button class="button button-text"><img class="icon" src="<?php echo BASE_URL; ?>/assets/media/add.png" alt="" /> Nova O.S</button></a>
        </div>
    </article>

    <article class="flex center column" id="home-search">
        <input class="input" id="search" type="search" placeholder="Pesquisar por nº, cliente, modelo, IMEI ou defeito" />
        <div class="status-filter flex center wrap" id="status-filter">
            <button type="button" class="chip active" data-status="">Todas <span class="chip-count" id="count-all">0</span></button>
            <?php foreach(ORDER_STATUS as $key => $label): ?>
                <button type="button" class="chip" data-status="<?php echo $key; ?>"><?php echo $label; ?> <span class="chip-count" id="count-<?php echo $key; ?>">0</span></button>
            <?php endforeach; ?>
            <button type="button" class="chip chip-late" data-status="late">Atrasadas <span class="chip-count" id="count-late">0</span></button>
            <button type="button" class="chip chip-warranty" data-status="warranty" title="Retornos em garantia em aberto">Garantia <span class="chip-count" id="count-warranty">0</span></button>
            <?php if(count((new User())->members($_SESSION['id'])) > 1): ?>
                <button type="button" class="chip" data-status="mine" title="O.S em que você é o técnico responsável">Minhas <span class="chip-count" id="count-mine">0</span></button>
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

    <article id="orders-items">
        <div class="item flex center justify">
            <div class="item-desc">
                <h3 id="item-title" class="item-title">Carregando<span id="loading"></span></h3>
            </div>
        </div>
    </article>
</section>

<?php
    require_once("views/footer.php");
?>
