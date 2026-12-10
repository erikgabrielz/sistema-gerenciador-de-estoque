<?php
    require_once("views/header.php");
?>

<section class="container">
    <article class="title-container client-title">
        <div class="flex justify center title">
            <div>
                <h1>Adicionar ao estoque</h1>
                <p class="subtitle-muted">Cadastre uma peça ou acessório.</p>
            </div>
            <a class="label-link" href="/">&larr; Voltar para o estoque</a>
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

    <div class="client-page">
        <?php
            $action = BASE_URL."/home/addProduct";
            $current = [];
            $isEdit = false;
            require_once("views/home/form.php");
        ?>
    </div>
</section>

<?php
    require_once("views/footer.php");
?>
