<?php
    require_once("views/header.php");
?>

<section class="container">
    <article class="title-container client-title">
        <div class="flex justify center title">
            <div>
                <h1>Novo cliente</h1>
                <p class="subtitle-muted">Só nome e telefone são obrigatórios.</p>
            </div>
            <a class="label-link" href="/clientes">&larr; Voltar para clientes</a>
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
            $action = BASE_URL."/clientes/addCliente";
            $current = [];
            $isEdit = false;
            require_once("views/clients/form.php");
        ?>
    </div>
</section>

<?php
    require_once("views/footer.php");
?>
